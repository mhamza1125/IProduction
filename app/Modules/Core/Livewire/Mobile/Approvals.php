<?php

namespace App\Modules\Core\Livewire\Mobile;

use App\Modules\Core\Services\ApprovalInbox;
use App\Support\Documents\HasApprovalAmount;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Everything waiting for the user's approval, on the phone (Y3). Same inbox as the desktop. */
#[Layout('layouts::mobile')]
#[Title('Approvals')]
class Approvals extends Component
{
    public function render(ApprovalInbox $inbox): View
    {
        $user = auth()->user();
        $docs = $inbox->for($user, 100)->map(fn ($d) => [
            'type' => $d->documentType(), 'id' => $d->getKey(), 'number' => (string) $d->getAttribute('number'),
            'label' => str(class_basename($d))->headline()->toString(), 'date' => Format::date($d->documentDate()),
            'amount' => $d instanceof HasApprovalAmount ? Format::money(...$d->approvalAmount()) : null,
        ]);

        return view('core::livewire.mobile.approvals', ['docs' => $docs, 'queues' => $inbox->queues($user)]);
    }
}
