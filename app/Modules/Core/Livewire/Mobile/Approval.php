<?php

namespace App\Modules\Core\Livewire\Mobile;

use App\Modules\Core\Services\DocumentSummary;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\Approvals;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentCatalog;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Documents\SeparationOfDuties;
use App\Support\Documents\WorkflowWarnings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One document on the phone (Y3): key figures, lines and attachments, with
 * Approve and Reject (with a reason). It calls the same DocumentWorkflow as
 * the desktop, so permissions, approval levels, separation of duties and the
 * audit trail are identical.
 */
#[Layout('layouts::mobile')]
class Approval extends Component
{
    #[Locked]
    public string $type = '';

    #[Locked]
    public int $id = 0;

    public string $reason = '';

    public function mount(string $type, int $id): void
    {
        $this->type = $type;
        $this->id = $id;
        $doc = $this->document();
        abort_unless(auth()->user()?->can($doc->permissionKey().'.view') || auth()->user()?->can(app(ApprovalLimits::class)->permissionFor($doc)), 403);
    }

    private function document(): Model&Document
    {
        $class = app(DocumentCatalog::class)->classFor($this->type) ?? abort(404);

        return $class::query()->findOrFail($this->id);
    }

    public function approve(DocumentWorkflow $workflow): void
    {
        $doc = $this->document();
        $this->authorize(app(ApprovalLimits::class)->permissionFor($doc));
        $this->act(fn () => $workflow->approve($doc), __('Approved.'));
    }

    public function reject(DocumentWorkflow $workflow): void
    {
        $doc = $this->document();
        $this->authorize(app(ApprovalLimits::class)->permissionFor($doc));
        $this->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->act(fn () => $workflow->reject($doc, $this->reason), __('Rejected; the creator was told why.'));
    }

    private function act(callable $action, string $message): void
    {
        try {
            $action();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->reason = '';
        session()->flash('toast', trim($message.' '.implode(' ', WorkflowWarnings::pull())));
        $this->redirectRoute('mobile.approvals', navigate: true);
    }

    public function render(DocumentSummary $summary): View
    {
        $doc = $this->document();
        $limits = app(ApprovalLimits::class);
        $user = auth()->user();
        $canAct = $doc->getAttribute('status') === 'draft' && app(Approvals::class)->required($doc->documentType())
            && $user?->can($limits->permissionFor($doc)) && ! SeparationOfDuties::isCreator($doc->getAttribute('created_by'));

        return view('core::livewire.mobile.approval', [
            'doc' => $doc, 'label' => str(class_basename($doc))->headline()->toString(), 's' => $summary->for($doc),
            'next' => $limits->next($doc), 'steps' => count($limits->steps($doc)), 'trail' => $limits->history($doc),
            'canAct' => $canAct, 'refusal' => $canAct ? $limits->refusal($doc, $user) : null,
            'desktop' => app(DocumentCatalog::class)->url($doc),
        ])->title((string) $doc->getAttribute('number'));
    }
}
