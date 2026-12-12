@can('payroll.create')
    <x-card class="mb-6">
        <form wire:submit="createRun" class="flex flex-wrap items-end gap-3">
<x-form-errors />
            <x-input :label="__('Month')" type="month" wire:model="newMonth" required />
            <x-select :label="__('Department')" wire:model="newDepartment" :options="$departments" :placeholder="__('All departments')" />
            <x-select :label="__('Employee type')" wire:model="newType" :options="\App\Modules\People\Models\Employee::TYPES" :placeholder="__('All types')" />
            <x-button type="submit" icon="plus">{{ __('Create payroll') }}</x-button>
        </form>
    </x-card>
@endcan
