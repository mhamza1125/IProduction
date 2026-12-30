<?php

namespace App\Support\Livewire;

use App\Support\Dates;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Documents\PeriodLock;
use App\Support\Documents\Reversals;
use App\Support\Documents\WorkflowWarnings;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Approve / return to draft / post / cancel / reverse buttons for a document screen.
 *
 * The component defines:
 *   protected function document(): Model&Document     the record
 *   protected function postDocument(?string $override): void   calls the module's Post action
 *
 * Reasons (cancel, return to draft, period-lock override) are typed into
 * $actionReason by the confirmation modal in <x-document-actions>.
 */
trait HandlesDocumentActions
{
    public string $actionReason = '';

    /** Date of a reversal (Y-m-d), today unless changed. */
    public string $reverseDate = '';

    abstract protected function document(): Model&Document;

    abstract protected function postDocument(?string $overrideReason): void;

    public function approveDocument(): void
    {
        $doc = $this->document();
        // X3: a higher level needs its own permission (e.g. high-value documents).
        $this->authorize(app(ApprovalLimits::class)->permissionFor($doc));

        $this->runDocumentAction(fn () => app(DocumentWorkflow::class)->approve($doc), 'Approved.');
    }

    public function returnDocumentToDraft(): void
    {
        $doc = $this->document();
        $this->authorize($doc->permissionKey().'.approve');

        $this->runDocumentAction(fn () => app(DocumentWorkflow::class)->returnToDraft($doc, $this->actionReason), 'Returned to draft.');
    }

    public function postDocumentAction(): void
    {
        $doc = $this->document();
        $this->authorize($doc->permissionKey().'.post');

        $override = null;
        if (app(PeriodLock::class)->isLocked($doc->documentDate())) {
            $this->authorize('period_lock.override');
            $override = $this->actionReason;
        }

        $this->runDocumentAction(fn () => $this->postDocument($override), 'Posted.');
    }

    public function cancelDocument(): void
    {
        $doc = $this->document();
        $this->authorize($doc->permissionKey().'.cancel');

        $this->runDocumentAction(fn () => app(DocumentWorkflow::class)->cancel($doc, $this->actionReason), 'Cancelled.');
    }

    /** Reverses a posted document (Support\Documents\Reversals): mirror journals, settled documents re-opened. */
    public function reverseDocument(): void
    {
        $doc = $this->document();
        $this->authorize($doc->permissionKey().'.reverse');
        $date = $this->reverseDate !== '' && Dates::isYmd($this->reverseDate) ? Carbon::parse($this->reverseDate) : now();

        $this->runDocumentAction(fn () => app(Reversals::class)->reverse($doc, $date, $this->actionReason), 'Reversed.');
    }

    private function runDocumentAction(callable $action, string $message): void
    {
        try {
            $action();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->actionReason = '';
        $this->dispatch('toast', message: $message);
        foreach (WorkflowWarnings::pull() as $warning) {
            $this->dispatch('toast', type: 'warning', message: $warning);
        }
        $this->dispatch('document-updated');
    }
}
