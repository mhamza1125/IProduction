@php
    $badge = ['ok' => 'text-success', 'warning' => 'text-warning', 'failed' => 'text-danger', 'info' => 'text-muted'];
    $word = ['ok' => __('OK'), 'warning' => __('Attention'), 'failed' => __('Problem'), 'info' => __('Info')];
@endphp
<div>
    <x-page-header :title="__('Settings')" :description="__('The health of this installation. Problems are checked every 10 minutes and sent to administrators as alerts.')" />
    @include('core::settings-tabs')
    <div class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-2" :title="__('System health')">
            <p class="mb-4 text-sm font-medium {{ $badge[$overall] }}">{{ $overall === 'ok' ? __('Everything is working.') : ($overall === 'warning' ? __('Some things need attention.') : __('There are problems.')) }}</p>
            <x-table>
                <x-slot:head>
                    <x-table.th>{{ __('Check') }}</x-table.th>
                    <x-table.th>{{ __('Status') }}</x-table.th>
                    <x-table.th>{{ __('Value') }}</x-table.th>
                </x-slot:head>
                @foreach ($checks as $check)
                    <tr wire:key="check-{{ $check->key }}">
                        <x-table.td>{{ $check->label }}</x-table.td>
                        <x-table.td><span class="font-medium {{ $badge[$check->status] }}">{{ $word[$check->status] }}</span></x-table.td>
                        <x-table.td>{{ $check->value }}@if ($check->detail)<div class="whitespace-pre-line text-xs text-subtle">{{ $check->detail }}</div>@endif</x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <x-slot:footer>
                @can('system.export')
                    <x-button variant="secondary" :href="route('core.system.support-bundle')" icon="archive">{{ __('Download support bundle') }}</x-button>
                @endcan
                <x-button type="button" wire:click="checkNow">{{ __('Check now') }}</x-button>
            </x-slot:footer>
        </x-card>

        <form wire:submit="saveThresholds" data-save-shortcut>
<x-form-errors />
            <x-card :title="__('Alert thresholds')">
                <div class="space-y-4">
                    <x-input :label="__('Alert when free disk is below (GB)')" type="number" min="1" wire:model="disk_min_gb" />
                    <x-input :label="__('Alert when the last backup is older than (hours)')" type="number" min="2" wire:model="backup_max_hours" />
                    <x-input :label="__('Restore check expected every (days)')" type="number" min="1" wire:model="verify_max_days" />
                    <x-input :label="__('Scheduler silent for more than (minutes)')" type="number" min="2" wire:model="scheduler_max_minutes" />
                    <x-input :label="__('Queue worker silent for more than (minutes)')" type="number" min="6" wire:model="queue_max_minutes" />
                </div>
                @can('settings.edit')
                    <x-slot:footer>
                        <x-button type="submit">{{ __('Save') }}</x-button>
                    </x-slot:footer>
                @endcan
            </x-card>
        </form>
    </div>
</div>
