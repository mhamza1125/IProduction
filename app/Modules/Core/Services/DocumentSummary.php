<?php

namespace App\Modules\Core\Services;

use App\Support\Documents\Document;
use App\Support\Documents\HasApprovalAmount;
use App\Support\Format;
use App\Support\Models\Attachable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * A short, read-only summary of any document for the phone approval screen
 * (Y3): who it is for, the amount, a few lines and the attachments.
 */
class DocumentSummary
{
    /**
     * @return array{party: string|null, amount: string|null, date: string, figures: array<string, string>, lines: list<array{0: string, 1: string}>, more: int, attachments: list<array{name: string, url: string}>}
     */
    public function for(Model&Document $doc): array
    {
        $party = null;
        foreach (['customer', 'vendor', 'employee', 'contractor', 'payee'] as $relation) {
            if (method_exists($doc, $relation) && ($p = $doc->{$relation}()->first()) instanceof Model) {
                $party = (string) $p->getAttribute('name');
                break;
            }
        }
        $amount = null;
        if ($doc instanceof HasApprovalAmount) {
            [$value, $currency] = $doc->approvalAmount();
            $amount = Format::money($value, $currency);
        }
        $figures = [];
        foreach (['reason' => 'Reason', 'notes' => 'Notes', 'reference' => 'Reference', 'due_date' => 'Due', 'required_date' => 'Required by'] as $attr => $label) {
            if (! array_key_exists($attr, $doc->getAttributes())) {
                continue;
            }
            $v = $doc->getAttribute($attr);
            if ($v !== null && $v !== '') {
                $figures[$label] = $v instanceof \DateTimeInterface ? Format::date($v) : mb_strimwidth((string) $v, 0, 200, '…');
            }
        }

        $lines = [];
        $more = 0;
        if (method_exists($doc, 'lines') && $doc->lines() instanceof Relation) {
            $all = $doc->lines()->get();
            $more = max(0, $all->count() - 10);
            foreach ($all->take(10) as $line) {
                $variant = method_exists($line, 'variant') ? $line->variant()->first() : null;
                $label = $variant?->getAttribute('sku') ?? (string) ((array_key_exists('description', $line->getAttributes()) ? $line->getAttribute('description') : null) ?? '#'.$line->getKey());
                $has = fn (string $a) => array_key_exists($a, $line->getAttributes()) ? $line->getAttribute($a) : null;
                $qty = $has('quantity');
                $value = $has('amount') ?? $has('line_total') ?? $has('debit');
                $lines[] = [$label, trim(($qty !== null ? Format::qty((string) $qty) : '').($value !== null ? ' · '.Format::money((string) $value) : ''))];
            }
        }

        $attachments = [];
        if ($doc instanceof Attachable) {
            foreach ($doc->attachments()->latest('id')->limit(10)->get() as $a) {
                $attachments[] = ['name' => (string) $a->getAttribute('original_name'), 'url' => route('core.attachments.download', $a)];
            }
        }

        return ['party' => $party, 'amount' => $amount, 'date' => Format::date($doc->documentDate()), 'figures' => $figures, 'lines' => $lines, 'more' => $more, 'attachments' => $attachments];
    }
}
