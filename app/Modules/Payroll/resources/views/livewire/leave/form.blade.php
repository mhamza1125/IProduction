<div>
    <x-page-header :title="$request ? 'Edit '.$request->number : __('New leave request')" :description="__('Approval is done by another user. Days are counted in half days and can exclude weekly offs.')" />
    <form wire:submit="save" data-save-shortcut>
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-select :label="__('Employee')" wire:model.live="employee_id" :options="$employees" :placeholder="__('Choose…')" required />
                <x-select :label="__('Leave type')" wire:model.live="leave_type_id" :options="$types" :placeholder="__('Choose…')" required />
                <x-input :label="__('Days')" type="number" step="0.5" min="0.5" wire:model="days" required :help="$balance !== null ? __('Balance: :b days', ['b' => \App\Support\Format::qty($balance)]) : null" />
                <x-date-input :label="__('From')" wire:model.live="from_date" required />
                <x-date-input :label="__('To')" wire:model="to_date" required />
                <x-input :label="__('Reason')" wire:model="reason" />
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-button variant="ghost" :href="$request ? route('payroll.leave.show', $request) : route('payroll.leave.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit">{{ __('Save draft') }}</x-button>
            </div>
        </x-card>
    </form>
</div>
