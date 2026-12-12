<div>
    <x-page-header title="{{ __('Settings') }}" description="{{ __('The company default payroll policy: how payroll calculates rates, attendance deductions, overtime and net pay. Employees given a named policy (HR › Payroll Policies) use that instead.') }}" />
    @include('core::settings-tabs')

    <form wire:submit="save" data-save-shortcut class="max-w-3xl">
<x-form-errors />
        <x-card>
            @include('payroll::partials.rules')
            <p class="mt-4 text-xs text-subtle">{{ __('Paid leave is never deducted. Calculated deductions can be edited on a draft payroll by users with permission, with a reason. Posted payrolls keep the rules they were calculated with.') }}</p>
            @can('settings.edit')
                <x-slot:footer><x-button type="submit">{{ __('Save') }}</x-button></x-slot:footer>
            @endcan
        </x-card>
    </form>
</div>
