<?php

namespace App\Support\Documents;

use App\Models\User;
use App\Modules\Core\Notifications\DocumentReturned;
use App\Modules\Core\Services\ApprovalNotices;
use App\Modules\Core\Services\NotificationPreferences;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Moves documents through Draft → Approved → Posted (or Cancelled).
 *
 * post() is the only way a document affects stock or accounts:
 *  - runs in one DB transaction: if any stock, journal or status change fails, nothing is saved;
 *  - locks the document row first, so double clicks and retries cannot post twice;
 *  - enforces approval settings and the period lock.
 *
 * Permission checks (e.g. "sales_orders.post") belong to the caller (Livewire
 * action or policy); this class enforces the business state rules.
 */
class DocumentWorkflow
{
    /** @var array<string, Closure(Model&Document): void> checks run before approval, keyed so repeated boots register once */
    private static array $beforeApprove = [];

    /**
     * Registers a check run inside approve() before the status changes (e.g. the
     * customer credit check on sales orders). It throws DocumentException to refuse.
     *
     * @param  Closure(Model&Document): void  $check
     */
    public static function beforeApprove(string $key, Closure $check): void
    {
        self::$beforeApprove[$key] = $check;
    }

    /** @var array<string, Closure(Model&Document): void> checks run inside post() before the effects, keyed */
    private static array $beforePost = [];

    /**
     * Registers a check run inside post() before the document's effects (e.g. the
     * budget check, X6). It throws DocumentException to refuse.
     *
     * @param  Closure(Model&Document): void  $check
     */
    public static function beforePost(string $key, Closure $check): void
    {
        self::$beforePost[$key] = $check;
    }

    public function __construct(
        private readonly Approvals $approvals,
        private readonly PeriodLock $periodLock,
        private readonly ApprovalLimits $limits,
    ) {}

    /**
     * @template T of Model&Document
     *
     * @param  T  $document
     * @return T
     */
    public function approve(Model&Document $document): Model&Document
    {
        return $this->transition($document, function (Model&Document $doc) {
            $this->expectStatus($doc, [DocumentStatus::DRAFT], 'approved');
            $levels = [];
            // When the document type needs approval, the approval is a control:
            // the creator cannot give it, whatever their role (Super Admin too).
            if ($this->approvals->required($doc->documentType())) {
                SeparationOfDuties::assertNotCreator($doc->getAttribute('created_by'), (string) $doc->getAttribute('number'));
                // X3: levels by amount, each by a different user; checks run before the last level.
                $next = $this->limits->next($doc);
                $final = $next === null || $next['level'] === count($this->limits->steps($doc));
                if ($final) {
                    foreach (self::$beforeApprove as $check) {
                        $check($doc);
                    }
                }
                $given = $this->limits->give($doc);
                $levels = ['level' => $given['step']['level'], 'of' => $given['of']];
                if (! $given['final']) {
                    $this->log($doc, 'approved', $levels + ['label' => $given['step']['label'], 'pending' => true]);
                    app(ApprovalNotices::class)->notify($doc);

                    return;
                }
            } else {
                foreach (self::$beforeApprove as $check) {
                    $check($doc);
                }
            }

            $doc->forceFill(['status' => DocumentStatus::APPROVED, 'approved_by' => auth()->id(), 'approved_at' => now()])->save();
            $this->log($doc, 'approved', $levels);
        });
    }

    /**
     * Approves a document created inside another one that went through its own
     * approval, such as orders and loans imported by an opening batch: the
     * batch was the control, so the person importing it is not the approver.
     *
     * @template T of Model&Document
     *
     * @param  T  $document
     * @return T
     */
    public function approveAsPartOf(Model&Document $document, Model&Document $parent): Model&Document
    {
        return $this->transition($document, function (Model&Document $doc) use ($parent) {
            $this->expectStatus($doc, [DocumentStatus::DRAFT], 'approved');

            $doc->forceFill(['status' => DocumentStatus::APPROVED, 'approved_by' => auth()->id(), 'approved_at' => now()])->save();
            $this->log($doc, 'approved', ['as_part_of' => (string) $parent->getAttribute('number')]);
        });
    }

    /**
     * @template T of Model&Document
     *
     * @param  T  $document
     * @return T
     */
    public function returnToDraft(Model&Document $document, string $reason): Model&Document
    {
        $this->requireReason($reason);

        return $this->transition($document, function (Model&Document $doc) use ($reason) {
            $this->expectStatus($doc, [DocumentStatus::APPROVED], 'returned to draft');

            $doc->forceFill(['status' => DocumentStatus::DRAFT, 'approved_by' => null, 'approved_at' => null])->save();
            $this->limits->void($doc, 'Returned to draft: '.$reason);
            $this->log($doc, 'returned to draft', ['reason' => $reason]);
            // Tell the creator (in the app, or by email if they chose so: P15).
            $creator = $doc->getAttribute('created_by') ? User::query()->find($doc->getAttribute('created_by')) : null;
            if ($creator && $creator->id !== auth()->id()) {
                $url = method_exists($doc, 'showUrl') ? $doc->showUrl() : null;
                app(NotificationPreferences::class)->send([$creator], new DocumentReturned((string) $doc->getAttribute('number'), $reason, $url), 'document_returned');
            }
        });
    }

    /**
     * An approver turns a draft down (Y3): it stays a draft for its creator to
     * fix or cancel, approvals given so far are voided, and the creator is told why.
     *
     * @template T of Model&Document
     *
     * @param  T  $document
     * @return T
     */
    public function reject(Model&Document $document, string $reason): Model&Document
    {
        $this->requireReason($reason);

        return $this->transition($document, function (Model&Document $doc) use ($reason) {
            $this->expectStatus($doc, [DocumentStatus::DRAFT], 'rejected');
            SeparationOfDuties::assertNotCreator($doc->getAttribute('created_by'), (string) $doc->getAttribute('number'));
            $this->limits->void($doc, 'Rejected: '.$reason);
            $this->log($doc, 'rejected', ['reason' => $reason]);
            $creator = $doc->getAttribute('created_by') ? User::query()->find($doc->getAttribute('created_by')) : null;
            if ($creator && $creator->id !== auth()->id()) {
                $url = method_exists($doc, 'showUrl') ? $doc->showUrl() : null;
                app(NotificationPreferences::class)->send([$creator], new DocumentReturned((string) $doc->getAttribute('number'), __('Rejected: :reason', ['reason' => $reason]), $url), 'document_returned');
            }
        });
    }

    /**
     * Posts the document. $effects receives the locked, fresh document and
     * writes stock movements, journals and anything else; it runs inside
     * the same transaction.
     *
     * @template T of Model&Document
     *
     * @param  T  $document
     * @param  Closure(T): void  $effects
     * @param  string  $postedStatus  Status after posting, if the document uses its own (e.g. "in_progress").
     * @param  list<string>|null  $fromStatuses  Statuses it may post from, for documents with their own steps
     *                                           before posting (a delivery posts once Packed); default: the approval setting.
     * @return T
     */
    public function post(Model&Document $document, Closure $effects, ?string $overrideReason = null, string $postedStatus = DocumentStatus::POSTED, ?array $fromStatuses = null): Model&Document
    {
        return $this->transition($document, function (Model&Document $doc) use ($effects, $overrideReason, $postedStatus, $fromStatuses) {
            if ($doc->getAttribute('posted_at') !== null) {
                throw new DocumentException("{$doc->getAttribute('number')} is already posted.");
            }

            $allowed = $fromStatuses ?? ($this->approvals->required($doc->documentType())
                ? [DocumentStatus::APPROVED]
                : [DocumentStatus::DRAFT, DocumentStatus::APPROVED]);

            $this->expectStatus($doc, $allowed, 'posted');
            $this->periodLock->assertOpen($doc->documentDate(), $overrideReason, $doc);
            foreach (self::$beforePost as $check) {
                $check($doc);
            }

            $this->periodLock->overriding($overrideReason, fn () => $effects($doc));

            $doc->forceFill(['status' => $postedStatus, 'posted_by' => auth()->id(), 'posted_at' => now()])->save();
            $this->log($doc, 'posted', $overrideReason ? ['override_reason' => $overrideReason] : []);
        });
    }

    /**
     * Cancels a document that has no posted effect.
     *
     * @template T of Model&Document
     *
     * @param  T  $document
     * @return T
     */
    public function cancel(Model&Document $document, string $reason): Model&Document
    {
        $this->requireReason($reason);

        return $this->transition($document, function (Model&Document $doc) use ($reason) {
            if ($doc->getAttribute('posted_at') !== null) {
                throw new DocumentException("{$doc->getAttribute('number')} is posted. Reverse it instead of cancelling.");
            }

            $this->expectStatus($doc, [DocumentStatus::DRAFT, DocumentStatus::APPROVED], 'cancelled');
            $this->limits->void($doc, 'Cancelled: '.$reason);

            $doc->forceFill([
                'status' => DocumentStatus::CANCELLED,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();
            $this->log($doc, 'cancelled', ['reason' => $reason]);
        });
    }

    /**
     * Deletes a draft and its children in one transaction, with the document locked and its
     * status checked under the lock (another user may have approved it since the page loaded).
     *
     * @template T of Model&Document
     *
     * @param  T  $document
     * @param  (Closure(T): mixed)|null  $children  removes lines and other child rows
     */
    public function deleteDraft(Model&Document $document, ?Closure $children = null): void
    {
        DB::transaction(function () use ($document, $children) {
            $locked = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());
            if ($locked->getAttribute('status') !== DocumentStatus::DRAFT) {
                throw new DocumentException("{$locked->getAttribute('number')} is no longer a draft and cannot be deleted.");
            }
            if ($children !== null) {
                $children($locked);
            }
            $locked->delete();
        });
    }

    /**
     * Locks the document row, re-reads it, and runs $change in a transaction.
     *
     * @template T of Model&Document
     *
     * @param  T  $document
     * @param  Closure(T): void  $change
     * @return T
     */
    private function transition(Model&Document $document, Closure $change): Model&Document
    {
        DB::transaction(function () use ($document, $change) {
            /** @var T $locked */
            $locked = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());
            $change($locked);
        });

        return $document->refresh();
    }

    /**
     * @param  list<string>  $allowed
     */
    private function expectStatus(Model&Document $doc, array $allowed, string $action): void
    {
        $status = (string) $doc->getAttribute('status');

        if (! in_array($status, $allowed, true)) {
            $label = DocumentStatus::LABELS[$status] ?? str_replace('_', ' ', $status);

            throw new DocumentException("{$doc->getAttribute('number')} is {$label} and cannot be {$action}.");
        }
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '') {
            throw new DocumentException('A reason is required.');
        }
        if (mb_strlen($reason) > 500) {
            throw new DocumentException('Keep the reason to 500 characters or fewer.');
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(Model $doc, string $event, array $properties = []): void
    {
        activity('documents')->performedOn($doc)->event($event)->withProperties($properties)->log(ucfirst($event));
    }
}
