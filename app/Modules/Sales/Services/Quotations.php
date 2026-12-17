<?php

namespace App\Modules\Sales\Services;

use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\People\Models\Customer;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sales quotations (P12): draft → sent → accepted / rejected / expired; a
 * revision copies the quotation under the same number with the next revision
 * and marks the old one "revised" (history kept). Converting creates a draft
 * sales order from all or chosen lines (quantity up to what is not ordered yet),
 * linked both ways.
 */
class Quotations
{
    public function __construct(private readonly DocumentNumber $numbers, private readonly SalesOrders $orders) {}

    /**
     * @param  array<string, mixed>  $header  customer_id, quote_date, valid_until, terms, notes
     * @param  list<array{item_variant_id: int|string, description?: string|null, quantity: string, unit_price: string, tax_rate?: string|null}>  $lines
     */
    public function save(?Quotation $quote, array $header, array $lines): Quotation
    {
        if ($quote && $quote->status !== 'draft') {
            throw new DocumentException("{$quote->label()} is {$quote->status}; make a revision to change it.");
        }
        if ($lines === []) {
            throw new DocumentException('Add at least one line.');
        }
        $customer = Customer::query()->findOrFail($header['customer_id']);
        $date = Carbon::parse($header['quote_date']);
        $valid = Carbon::parse($header['valid_until']);
        if ($valid->lt($date)) {
            throw new DocumentException('The quotation must be valid until its date or later.');
        }

        return Atomic::save(function () use ($quote, $header, $lines, $customer, $date, $valid) {
            $quote ??= new Quotation(['number' => $this->numbers->next('quotation', $date), 'revision' => 0, 'created_by' => auth()->id()]);
            $quote->fill(['customer_id' => $customer->id, 'currency_code' => $customer->currency_code, 'quote_date' => $date->format('Y-m-d'),
                'valid_until' => $valid->format('Y-m-d'), 'terms' => $header['terms'] ?? null ?: null, 'notes' => $header['notes'] ?? null ?: null, 'status' => 'draft'])->save();
            $quote->lines()->delete();
            $total = '0';
            foreach ($lines as $i => $l) {
                $variant = ItemVariant::query()->findOrFail($l['item_variant_id']);
                if (! is_numeric($l['quantity']) || Decimal::compare((string) $l['quantity'], '0') <= 0 || ! is_numeric($l['unit_price']) || Decimal::isNegative((string) $l['unit_price'])) {
                    throw new DocumentException('Line '.($i + 1).': enter a quantity above zero and a price.');
                }
                $lineTotal = Decimal::mul((string) $l['quantity'], (string) $l['unit_price']);
                $quote->lines()->create(['item_variant_id' => $variant->id, 'description' => ($l['description'] ?? null) ?: null, 'quantity' => (string) $l['quantity'],
                    'unit_price' => (string) $l['unit_price'], 'tax_rate' => ($l['tax_rate'] ?? '') === '' ? null : $l['tax_rate'], 'line_total' => $lineTotal, 'sort_order' => $i]);
                $total = Decimal::add($total, $lineTotal);
            }
            $quote->forceFill(['total' => $total])->save();

            return $quote;
        }, retry: $quote === null);
    }

    public function send(Quotation $quote): Quotation
    {
        return $this->transition($quote, ['draft'], 'sent', null, ['sent_at' => now()]);
    }

    public function accept(Quotation $quote): Quotation
    {
        if ($quote->valid_until->lt(today())) {
            throw new DocumentException("{$quote->label()} expired on ".$quote->valid_until->format('Y-m-d').'; make a revision.');
        }

        return $this->transition($quote, ['draft', 'sent'], 'accepted', null, ['decided_at' => now()]);
    }

    public function reject(Quotation $quote, string $reason): Quotation
    {
        if (trim($reason) === '') {
            throw new DocumentException('A reason is required.');
        }

        return $this->transition($quote, ['draft', 'sent'], 'rejected', $reason, ['decided_at' => now()]);
    }

    /** Marks quotations past their validity as expired (scheduled daily). Returns how many. */
    public function expire(?CarbonInterface $today = null): int
    {
        $today ??= today();
        $count = 0;
        foreach (Quotation::query()->whereIn('status', ['draft', 'sent'])->whereDate('valid_until', '<', $today->format('Y-m-d'))->get() as $q) {
            $this->transition($q, ['draft', 'sent'], 'expired', 'Validity ended');
            $count++;
        }

        return $count;
    }

    /** A new revision (draft) copying this one; the old one is kept as "revised". */
    public function revise(Quotation $quote, ?string $validUntil = null): Quotation
    {
        if (! in_array($quote->status, ['draft', 'sent', 'rejected', 'expired'], true)) {
            throw new DocumentException("{$quote->label()} is {$quote->status} and cannot be revised.");
        }
        if (Quotation::query()->where('previous_id', $quote->id)->exists()) {
            throw new DocumentException("{$quote->label()} was already revised.");
        }

        return DB::transaction(function () use ($quote, $validUntil) {
            $new = $quote->replicate(['status', 'sent_at', 'decided_at', 'status_reason']);
            $days = max(1, (int) $quote->quote_date->diffInDays($quote->valid_until));
            $new->fill(['revision' => $quote->revision + 1, 'previous_id' => $quote->id, 'status' => 'draft', 'quote_date' => today()->format('Y-m-d'),
                'valid_until' => $validUntil ?: today()->addDays($days)->format('Y-m-d'), 'created_by' => auth()->id()])->save();
            foreach ($quote->lines as $l) {
                $new->lines()->create($l->only(['item_variant_id', 'description', 'quantity', 'unit_price', 'tax_rate', 'line_total', 'sort_order']));
            }
            $this->transition($quote, ['draft', 'sent', 'rejected', 'expired'], 'revised', 'Replaced by revision '.$new->revision);

            return $new;
        });
    }

    /**
     * Creates a draft sales order from the quotation: every open line, or the chosen
     * line ids with quantities (up to what is not ordered yet).
     *
     * @param  array<int, string>|null  $quantities  quotation line id => quantity
     */
    public function convert(Quotation $quote, ?array $quantities = null, ?string $orderDate = null): SalesOrder
    {
        if (! in_array($quote->status, Quotation::OPEN, true)) {
            throw new DocumentException("{$quote->label()} is {$quote->status}; it cannot become an order.");
        }

        return DB::transaction(function () use ($quote, $quantities, $orderDate) {
            $quote = Quotation::query()->lockForUpdate()->findOrFail($quote->id);
            if ($quote->status !== 'accepted') {
                $this->accept($quote);
                $quote->refresh();
            }
            $lines = [];
            $links = [];
            foreach ($quote->lines()->lockForUpdate()->get() as $l) {
                $qty = $quantities === null ? $l->openQty() : (string) ($quantities[$l->id] ?? '0');
                if (! is_numeric($qty) || Decimal::compare($qty, '0') <= 0) {
                    continue;
                }
                if (Decimal::compare($qty, $l->openQty()) > 0) {
                    throw new DocumentException("Only {$l->openQty()} of a line is not ordered yet.");
                }
                $lines[] = ['item_variant_id' => $l->item_variant_id, 'description' => $l->description, 'quantity' => $qty, 'unit_price' => (string) $l->unit_price,
                    'tax_rate' => $l->tax_rate === null ? '' : (string) $l->tax_rate, 'due_date' => null];
                $links[] = [$l, $qty];
            }
            if ($lines === []) {
                throw new DocumentException('Nothing left to order on this quotation.');
            }
            $order = $this->orders->save(null, ['customer_id' => $quote->customer_id, 'order_date' => $orderDate ?: today()->format('Y-m-d'),
                'payment_terms' => $quote->terms, 'notes' => 'From quotation '.$quote->label()], $lines);
            $order->forceFill(['quotation_id' => $quote->id])->save();
            $orderLines = $order->lines()->orderBy('sort_order')->get()->values();
            foreach ($links as $k => [$line, $qty]) {
                $line->forceFill(['ordered_qty' => Decimal::add($line->ordered_qty, $qty, 4)])->save();
                SalesOrderLine::query()->whereKey($orderLines[$k]->id)->update(['quotation_line_id' => $line->id]);
            }
            activity('documents')->performedOn($quote)->event('converted')->withProperties(['order' => $order->number])->log('Converted to sales order');

            return $order;
        });
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $extra
     */
    private function transition(Quotation $quote, array $from, string $to, ?string $reason = null, array $extra = []): Quotation
    {
        if (! in_array($quote->status, $from, true)) {
            throw new DocumentException("{$quote->label()} is {$quote->status}.");
        }
        $quote->forceFill(['status' => $to, 'status_reason' => $reason ?? $quote->status_reason] + $extra)->save();
        activity('documents')->performedOn($quote)->event($to)->withProperties(['reason' => $reason])->log(ucfirst($to));

        return $quote;
    }
}
