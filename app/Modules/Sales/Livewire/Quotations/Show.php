<?php

namespace App\Modules\Sales\Livewire\Quotations;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\Quotations;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public Quotation $quotation;

    public string $reason = '';

    /** @var array<int, string> line id => quantity to order */
    public array $convertQty = [];

    public function mount(Quotation $quotation): void
    {
        $this->quotation = $quotation;
        foreach ($quotation->lines as $l) {
            $this->convertQty[$l->id] = rtrim(rtrim($l->openQty(), '0'), '.');
        }
    }

    private function run(callable $action, string $message): mixed
    {
        try {
            $result = $action();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return null;
        }
        $this->reason = '';
        $this->quotation->refresh();
        $this->dispatch('toast', message: $message);

        return $result;
    }

    public function send(Quotations $q): void
    {
        $this->authorize('quotations.edit');
        $this->run(fn () => $q->send($this->quotation), __('Marked as sent.'));
    }

    public function accept(Quotations $q): void
    {
        $this->authorize('quotations.edit');
        $this->run(fn () => $q->accept($this->quotation), __('Accepted.'));
    }

    public function reject(Quotations $q): void
    {
        $this->authorize('quotations.edit');
        $this->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->run(fn () => $q->reject($this->quotation, $this->reason), __('Rejected.'));
    }

    public function revise(Quotations $q): void
    {
        $this->authorize('quotations.create');
        $new = $this->run(fn () => $q->revise($this->quotation), __('Revision created.'));
        if ($new instanceof Quotation) {
            $this->redirectRoute('sales.quotations.edit', $new, navigate: true);
        }
    }

    public function convert(Quotations $q): void
    {
        $this->authorize('quotations.edit');
        $this->authorize('sales_orders.create');
        $this->validate(['convertQty.*' => ['nullable', 'numeric', 'min:0', 'max:99999999999999']]);
        $order = $this->run(fn () => $q->convert($this->quotation, array_map('strval', $this->convertQty)), __('Sales order created.'));
        if ($order !== null) {
            $this->redirectRoute('sales.orders.show', $order, navigate: true);
        }
    }

    public function delete(): void
    {
        $this->authorize('quotations.delete');
        abort_unless($this->quotation->status === 'draft' && $this->quotation->revision === 0, 403);
        $this->quotation->lines()->delete();
        $this->quotation->delete();
        session()->flash('toast', __('Draft deleted.'));
        $this->redirectRoute('sales.quotations.index', navigate: true);
    }

    public function render(): View
    {
        return view('sales::livewire.quotations.show', [
            'lines' => $this->quotation->lines()->with('variant.item')->get(),
            'revisions' => Quotation::query()->where('number', $this->quotation->number)->orderBy('revision')->get(),
            'orders' => $this->quotation->orders()->get(),
        ])->title($this->quotation->label());
    }
}
