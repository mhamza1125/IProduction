<?php

namespace App\Support\Documents;

use App\Models\User;
use App\Modules\Core\Models\ApprovalLevel;
use App\Modules\Core\Models\DocumentApproval;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Approval limits by amount (X3).
 *
 * Level 1 is the type's "requires approval" setting and applies to every
 * amount (so installs without levels behave as before). Extra levels apply
 * when the amount in base currency is above their minimum and need their own
 * permission. Every level is given by a different user, never the creator.
 * Each approval stores the amount approved: if the amount later goes above
 * it, that approval no longer counts and the document returns for approval.
 *
 * @phpstan-type Step array{level: int, permission: string|null, label: string, min_amount: string}
 */
class ApprovalLimits
{
    /** @var (Closure(string, string, CarbonInterface): ?string)|null converts an amount to base currency, null when no rate */
    private static ?Closure $converter = null;

    /** @var array<string, Collection<int, ApprovalLevel>> */
    private array $levelCache = [];

    public function __construct(private readonly Approvals $approvals) {}

    /** @param  Closure(string, string, CarbonInterface): ?string  $converter */
    public static function convertUsing(Closure $converter): void
    {
        self::$converter = $converter;
    }

    /** @return Collection<int, ApprovalLevel> */
    public function levels(string $documentType): Collection
    {
        return $this->levelCache[$documentType] ??= ApprovalLevel::query()->where('document_type', $documentType)->orderBy('min_amount')->get();
    }

    public function forgetCache(): void
    {
        $this->levelCache = [];
    }

    /**
     * The amount in base currency, or null when the document has no amount or
     * no exchange rate is known (then every level is needed).
     */
    public function baseAmount(Model&Document $document): ?string
    {
        if (! $document instanceof HasApprovalAmount) {
            return null;
        }
        [$amount, $currency] = $document->approvalAmount();
        if ($currency === '' || $currency === base_currency()) {
            return Decimal::round($amount, 2);
        }
        $converted = self::$converter ? (self::$converter)($amount, $currency, $document->documentDate()) : null;

        return $converted === null ? null : Decimal::round($converted, 2);
    }

    /**
     * The levels this document needs now, lowest first ([] when the type needs no approval).
     *
     * @return list<Step>
     */
    public function steps(Model&Document $document): array
    {
        $type = $document->documentType();
        if (! $this->approvals->required($type)) {
            return [];
        }
        $steps = [['level' => 1, 'permission' => null, 'label' => (string) __('Approval'), 'min_amount' => '0.00']];
        if (! $document instanceof HasApprovalAmount) {
            return $steps;
        }
        $amount = $this->baseAmount($document);
        foreach ($this->levels($type)->values() as $i => $level) {
            if ($amount === null || Decimal::compare($amount, $level->min_amount) > 0) {
                $steps[] = ['level' => $i + 2, 'permission' => $level->permission, 'label' => $level->label, 'min_amount' => $level->min_amount];
            }
        }

        return $steps;
    }

    /**
     * Approvals given in the current round that still cover the amount.
     *
     * @return Collection<int, DocumentApproval>
     */
    public function valid(Model&Document $document): Collection
    {
        $amount = $this->baseAmount($document);
        $covers = $document instanceof HasApprovalAmount;

        return $this->current($document)->filter(fn (DocumentApproval $a) => ! $covers
            || ($amount === null ? $a->amount === null : ($a->amount !== null && Decimal::compare($amount, $a->amount) <= 0)))->values();
    }

    /**
     * The next level to give, or null when every needed level has been given.
     *
     * @return Step|null
     */
    public function next(Model&Document $document): ?array
    {
        $given = $this->valid($document)->pluck('level')->all();
        foreach ($this->steps($document) as $step) {
            if (! in_array($step['level'], $given, true)) {
                return $step;
            }
        }

        return null;
    }

    /** The permission the next approver needs. */
    public function permissionFor(Model&Document $document): string
    {
        return ($this->next($document)['permission'] ?? null) ?: $document->permissionKey().'.approve';
    }

    /** Why $user cannot give the next level now, or null when they can. */
    public function refusal(Model&Document $document, ?User $user): ?string
    {
        $step = $this->next($document);
        if ($step === null || $user === null) {
            return null;
        }
        if (! $user->can($this->permissionFor($document))) {
            return __('Level :level (:label) needs another permission.', ['level' => $step['level'], 'label' => $step['label']]);
        }
        $mine = $this->valid($document)->firstWhere('user_id', $user->id);
        if ($mine) {
            return __('You approved level :mine, so another user must approve level :level.', ['mine' => $mine->level, 'level' => $step['level']]);
        }

        return null;
    }

    /**
     * Records the next level as given by the signed-in user. Returns the step
     * and whether it was the last one needed.
     *
     * @return array{step: Step, final: bool, of: int}
     */
    public function give(Model&Document $document): array
    {
        $step = $this->next($document) ?? throw new DocumentException('Nothing is waiting for approval.');
        $refusal = $this->refusal($document, auth()->user());
        if ($refusal !== null) {
            throw new DocumentException($refusal);
        }
        // Approvals that no longer cover the amount are voided so the history reads clearly.
        $validIds = $this->valid($document)->pluck('id')->all();
        $this->current($document)->whereNotIn('id', $validIds)->each(fn (DocumentApproval $a) => $a->update(['voided_at' => now(), 'void_reason' => 'Amount increased']));

        DocumentApproval::query()->create([
            'approvable_type' => $document->getMorphClass(), 'approvable_id' => $document->getKey(), 'level' => $step['level'],
            'amount' => $this->baseAmount($document), 'user_id' => auth()->id(), 'approved_at' => now(),
        ]);
        // Lower levels are already given (this was the first missing one), so it is the last when no level is above it.
        $steps = $this->steps($document);

        return ['step' => $step, 'final' => $step['level'] === end($steps)['level'], 'of' => count($steps)];
    }

    public function void(Model&Document $document, string $reason): void
    {
        DocumentApproval::query()->where('approvable_type', $document->getMorphClass())->where('approvable_id', $document->getKey())
            ->whereNull('voided_at')->update(['voided_at' => now(), 'void_reason' => mb_substr($reason, 0, 255)]);
    }

    /**
     * True when an approved (not posted) document now needs a level it does
     * not have, e.g. after its amount went up. Documents approved before
     * levels existed (no approval rows) are left alone.
     */
    public function needsReapproval(Model&Document $document): bool
    {
        return $this->current($document)->isNotEmpty() && $this->next($document) !== null;
    }

    /** @return Collection<int, DocumentApproval> every approval, oldest first, for the history */
    public function history(Model&Document $document): Collection
    {
        return DocumentApproval::query()->with('user')->where('approvable_type', $document->getMorphClass())
            ->where('approvable_id', $document->getKey())->orderBy('id')->get();
    }

    /** @return Collection<int, DocumentApproval> */
    private function current(Model&Document $document): Collection
    {
        if (! $document->exists) {
            return collect();
        }

        return DocumentApproval::query()->where('approvable_type', $document->getMorphClass())
            ->where('approvable_id', $document->getKey())->whereNull('voided_at')->orderBy('level')->get();
    }
}
