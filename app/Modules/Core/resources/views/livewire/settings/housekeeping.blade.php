<div>
    <x-page-header :title="__('Settings')" :description="__('How long old records are kept. Housekeeping runs every night and removes what is past its time.')" />
    @include('core::settings-tabs')
    <div class="grid gap-6 lg:grid-cols-2">
        <form wire:submit="save" data-save-shortcut>
<x-form-errors :for="['activity_years', 'notifications_days', 'failed_jobs_days', 'temp_files_hours']" />
            <x-card :title="__('Retention')">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input :label="__('Audit log (years)')" type="number" min="0" max="50" wire:model="activity_years" :help="__('0 keeps it forever. History of posted documents is always kept.')" />
                    <x-input :label="__('Read notifications (days)')" type="number" min="7" max="3650" wire:model="notifications_days" />
                    <x-input :label="__('Failed background jobs (days)')" type="number" min="1" max="3650" wire:model="failed_jobs_days" />
                    <x-input :label="__('Temporary upload and export files (hours)')" type="number" min="1" max="720" wire:model="temp_files_hours" />
                </div>
                <p class="mt-4 text-sm text-muted">{{ __('Database backups are kept :n days (BACKUP_KEEP_DAYS on the server, never fewer than 7).', ['n' => $backupDays]) }}</p>
                @can('settings.edit')
                    <x-slot:footer>
                        <x-button type="button" variant="secondary" wire:click="runNow" wire:confirm="{{ __('Run housekeeping now?') }}">{{ __('Run now') }}</x-button>
                        <x-button type="submit">{{ __('Save') }}</x-button>
                    </x-slot:footer>
                @endcan
            </x-card>
        </form>

        <x-card :title="__('History')" :description="__('Every rule run, newest first.')">
            <x-table>
                <x-slot:head>
                    <x-table.th>{{ __('When') }}</x-table.th>
                    <x-table.th>{{ __('Rule') }}</x-table.th>
                    <x-table.th align="right">{{ __('Removed') }}</x-table.th>
                    <x-table.th>{{ __('By') }}</x-table.th>
                </x-slot:head>
                @forelse ($runs as $run)
                    <tr>
                        <x-table.td>@date($run->created_at) {{ $run->created_at->format('H:i') }}</x-table.td>
                        <x-table.td>{{ __($rules[$run->rule] ?? $run->rule) }}@if ($run->error)<div class="text-xs text-danger">{{ $run->error }}</div>@endif</x-table.td>
                        <x-table.td align="right">{{ number_format($run->removed) }}</x-table.td>
                        <x-table.td>{{ $run->user?->name ?? __('Schedule') }}</x-table.td>
                    </tr>
                @empty
                    <tr><x-table.td colspan="4" class="text-subtle">{{ __('Housekeeping has not run yet.') }}</x-table.td></tr>
                @endforelse
            </x-table>
        </x-card>
    </div>
</div>
