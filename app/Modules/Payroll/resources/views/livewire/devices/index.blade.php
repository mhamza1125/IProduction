<div>
    <x-page-header :title="__('Attendance devices')" :description="__('Punches from attendance devices or their export files. Map each device user number to an employee; re-importing a file never adds a punch twice.')">
        @can('attendance_devices.create')
            <x-button icon="plus" wire:click="create">{{ __('New device') }}</x-button>
        @endcan
    </x-page-header>

    @if ($showForm)
        <form wire:submit="saveDevice" class="mb-6 max-w-3xl">
<x-form-errors />
            <x-card :title="$editingId ? __('Edit device') : __('New device')">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input :label="__('Name')" wire:model="device.name" required />
                    <x-select :label="__('Type')" wire:model.live="device.driver" :options="$drivers" />
                    @foreach ($driverSettings as $key => $label)
                        <x-input :label="__($label)" wire:model="device.settings.{{ $key }}" />
                    @endforeach
                    <x-input :label="__('Folder for the scheduled import')" wire:model="device.import_path" :help="__('A folder inside storage/app/attendance on the server; new files there are imported every hour. Leave empty to import by hand only.')" class="sm:col-span-2" />
                    <x-checkbox wire:model="device.is_active" :label="__('Active')" />
                </div>
                <x-slot:footer>
                    <x-button type="button" variant="ghost" wire:click="$set('showForm', false)">{{ __('Cancel') }}</x-button>
                    <x-button type="submit">{{ __('Save') }}</x-button>
                </x-slot:footer>
            </x-card>
        </form>
    @endif

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <select wire:model.live="deviceId" aria-label="{{ __('Device') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
            @foreach ($devices as $d)<option value="{{ $d->id }}">{{ $d->name }}@if (! $d->is_active) ({{ __('inactive') }})@endif</option>@endforeach
        </select>
        @if ($current)
            @can('attendance_devices.edit')
                <x-button variant="ghost" size="sm" wire:click="edit({{ $current->id }})">{{ __('Edit') }}</x-button>
            @endcan
            <span class="text-xs text-subtle">{{ $drivers[$current->driver] ?? $current->driver }} · {{ __('last import') }}: {{ $current->last_imported_at ? \App\Support\Format::datetime($current->last_imported_at) : '—' }}</span>
        @endif
    </div>

    @if ($current)
        <div class="grid gap-6 xl:grid-cols-2">
            @can('attendance_devices.create')
                <form wire:submit="importNow">
<x-form-errors :for="['file']" />
                    <x-card :title="__('Import now')">
                        <input type="file" wire:model="file" aria-label="{{ __('Attendance file') }}" class="text-sm">
                        @error('file')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        <x-slot:footer>
                            @if ($current->import_path)
                                <x-button type="button" variant="secondary" wire:click="importFolder" class="me-auto">{{ __('Import the folder now') }}</x-button>
                            @endif
                            <x-button type="submit">{{ __('Import file') }}</x-button>
                        </x-slot:footer>
                    </x-card>
                </form>
            @endcan

            <form wire:submit="saveMapping">
<x-form-errors :for="['mapping']" />
                <x-card :title="__('Device users')" :padding="false">
                    <x-table :empty="__('No user numbers yet: they appear after the first import.')">
                        <x-slot:head><x-table.th>{{ __('User no.') }}</x-table.th><x-table.th>{{ __('Employee') }}</x-table.th></x-slot:head>
                        @foreach ($users as $u)
                            <tr wire:key="du-{{ $u->id }}">
                                <x-table.td class="font-mono">
                                    {{ $u->device_user_id }}
                                    @if (! $u->employee_id)
                                        <x-badge color="amber">{{ __('not mapped') }}</x-badge>
                                    @endif
                                </x-table.td>
                                <x-table.td>
                                    <select wire:model="mapping.{{ $u->id }}" aria-label="{{ __('Employee') }}" class="w-full rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong">
                                        <option value="">—</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
                                    </select>
                                </x-table.td>
                            </tr>
                        @endforeach
                    </x-table>
                    @can('attendance_devices.edit')
                        <x-slot:footer><x-button type="submit">{{ __('Save mapping') }}</x-button></x-slot:footer>
                    @endcan
                </x-card>
            </form>
        </div>

        <x-card :title="__('Import log')" :padding="false" class="mt-6">
            <x-table :empty="__('No imports yet.')">
                <x-slot:head><x-table.th>{{ __('When') }}</x-table.th><x-table.th>{{ __('File') }}</x-table.th><x-table.th>{{ __('By') }}</x-table.th><x-table.th align="right">{{ __('Read') }}</x-table.th><x-table.th align="right">{{ __('Added') }}</x-table.th><x-table.th align="right">{{ __('Duplicates') }}</x-table.th><x-table.th align="right">{{ __('Not mapped') }}</x-table.th><x-table.th>{{ __('Errors') }}</x-table.th></x-slot:head>
                @foreach ($imports as $i)
                    <tr wire:key="ai-{{ $i->id }}">
                        <x-table.td>@datetime($i->created_at)</x-table.td><x-table.td>{{ $i->file_name }}</x-table.td>
                        <x-table.td>{{ $i->trigger === 'scheduled' ? __('Scheduled') : $i->creator?->name }}</x-table.td>
                        <x-table.td align="right">{{ $i->rows_read }}</x-table.td><x-table.td align="right">{{ $i->added }}</x-table.td><x-table.td align="right">{{ $i->duplicates }}</x-table.td><x-table.td align="right">{{ $i->unmapped }}</x-table.td>
                        <x-table.td class="text-xs text-danger">{{ implode(' · ', array_slice($i->errors ?? [], 0, 3)) }}@if (count($i->errors ?? []) > 3) {{ __('and :n more', ['n' => count($i->errors) - 3]) }}@endif</x-table.td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
    @endif

    @can('attendance_devices.edit')
        <form wire:submit="saveShift" class="mt-6 max-w-3xl">
<x-form-errors :for="['shift']" />
            <x-card :title="__('Company default shift')" :description="__('Late is counted after the shift start plus the grace minutes; overtime after the shift end, from the minutes set here. Other shifts, night shifts and who works them are in HR › Pay Setup.')">
                <div class="grid gap-4 sm:grid-cols-4">
                    <x-input :label="__('Starts')" type="time" wire:model="shift.shift_start" required />
                    <x-input :label="__('Ends')" type="time" wire:model="shift.shift_end" required />
                    <x-input :label="__('Early leave grace (min)')" type="number" min="0" wire:model="shift.early_grace_minutes" required />
                    <x-input :label="__('Overtime counts from (min)')" type="number" min="1" wire:model="shift.overtime_after_minutes" required />
                </div>
                <x-slot:footer><x-button type="submit">{{ __('Save shift') }}</x-button></x-slot:footer>
            </x-card>
        </form>
    @endcan
</div>
