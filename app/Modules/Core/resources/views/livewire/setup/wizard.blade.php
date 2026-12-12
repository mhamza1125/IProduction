<div>
    <x-page-header title="{{ __('Setup') }}" description="{{ __('First-run setup. Work through the steps in any order; progress is saved, so you can come back later.') }}" />

    @if ($readOnly)
        <p class="mb-4 rounded-md bg-sunken p-3 text-sm text-muted">{{ __('Go-live is locked: this checklist is read-only. Change settings on their own screens.') }}</p>
    @endif

    <div class="grid gap-6 lg:grid-cols-[16rem_1fr]">
        <nav aria-label="{{ __('Setup steps') }}">
            <ol class="space-y-1">
                @foreach ($steps as $key => [$title])
                    <li>
                        <button type="button" wire:click="go('{{ $key }}')" data-step="{{ $key }}" @class([
                            'flex w-full items-center gap-2 rounded-md px-3 py-2 text-start text-sm',
                            'bg-selected text-selected-fg' => $step === $key,
                            'text-muted hover:bg-hover' => $step !== $key,
                        ])>
                            <span @class(['flex size-5 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold', 'bg-primary text-white' => $status[$key], 'ring-1 ring-line-strong text-subtle' => ! $status[$key]])>
                                @if ($status[$key]) ✓ @else {{ $loop->iteration }} @endif
                            </span>
                            {{ __($title) }}
                        </button>
                    </li>
                @endforeach
            </ol>
            <p class="mt-3 px-3 text-xs text-subtle">{{ __(':done of :total steps done', ['done' => count(array_filter($status)), 'total' => count($status)]) }}</p>
        </nav>

        <x-card :title="__($steps[$step][0])">
            <p class="mb-4 text-sm text-muted">{{ __($steps[$step][1]) }}</p>

            @if ($step === 'company')
                <form wire:submit="saveCompany" class="grid gap-4 sm:grid-cols-2">
<x-form-errors :for="['name', 'address', 'phone', 'email']" />
                    <x-input label="{{ __('Company name') }}" wire:model="name" required class="sm:col-span-2" />
                    <x-textarea label="{{ __('Address') }}" wire:model="address" rows="2" class="sm:col-span-2" />
                    <x-input label="{{ __('Phone') }}" wire:model="phone" />
                    <x-input label="{{ __('Email') }}" type="email" wire:model="email" />
                    @can('settings.edit') @unless ($readOnly) <div class="sm:col-span-2"><x-button type="submit">{{ __('Save and continue') }}</x-button></div> @endunless @endcan
                </form>
            @elseif ($step === 'regional')
                <form wire:submit="saveRegional" class="grid gap-4 sm:grid-cols-2">
<x-form-errors :for="['country_pack', 'base_currency', 'timezone', 'date_format']" />
                    <x-select label="{{ __('Country pack') }}" wire:model.live="country_pack" :options="$packs" />
                    <x-select label="{{ __('Base currency') }}" wire:model="base_currency" :options="$currencies" :disabled="$baseLocked" help="{{ $baseLocked ? __('Locked: journals are posted.') : '' }}" />
                    <x-input label="{{ __('Timezone') }}" wire:model="timezone" list="setup-timezones" />
                    <datalist id="setup-timezones">@foreach (timezone_identifiers_list() as $tz)<option value="{{ $tz }}"></option>@endforeach</datalist>
                    <x-select label="{{ __('Date format') }}" wire:model="date_format" :options="$dateFormats" />
                    <p class="text-xs text-subtle sm:col-span-2">{{ __('Number format, fiscal year and the company tax IDs are in Settings › Company.') }}</p>
                    @can('settings.edit') @unless ($readOnly) <div class="sm:col-span-2"><x-button type="submit">{{ __('Save and continue') }}</x-button></div> @endunless @endcan
                </form>
            @elseif ($step === 'modules')
                <form wire:submit="saveModules" class="space-y-4">
<x-form-errors :for="['edition']" />
                    @if ($licensed)
                        <p class="text-sm">{{ __('The installed licence decides the modules') }}: <strong>{{ modules()->editionLabel() }}</strong>.</p>
                    @else
                        <x-select label="{{ __('Edition') }}" wire:model="edition" :options="$editions" placeholder="{{ __('Choose…') }}" help="{{ __('Single modules can be switched in Settings › Modules.') }}" />
                    @endif
                    @can('settings.edit') @unless ($readOnly) <x-button type="submit">{{ __('Save and continue') }}</x-button> @endunless @endcan
                </form>
            @elseif ($step === 'chart')
                @if ($chartLocked)
                    <p class="text-sm text-muted">{{ __('Journals are posted, so the template can no longer be applied. Edit accounts in Finance › Chart of Accounts.') }}</p>
                @else
                    <form wire:submit="applyChart" class="space-y-4">
<x-form-errors :for="['template', 'accounts']" />
                        <div class="flex flex-wrap items-end gap-3">
                            <x-select label="{{ __('Template') }}" wire:model="template" :options="$templates" />
                            <x-button type="button" variant="secondary" wire:click="loadTemplate">{{ __('Load') }}</x-button>
                        </div>
                        @if ($templateInfo)<p class="text-xs text-subtle">{{ $templateInfo['description'] ?? '' }}</p>@endif
                        <div class="max-h-[28rem] overflow-y-auto rounded-md ring-1 ring-line">
                            <table class="w-full text-sm">
                                <thead class="sticky top-0 bg-sunken text-start text-xs text-subtle"><tr><th class="px-3 py-2">{{ __('Code') }}</th><th class="px-3 py-2">{{ __('Name') }}</th><th class="px-3 py-2">{{ __('Type') }}</th><th class="px-3 py-2">{{ __('Used by posting') }}</th></tr></thead>
                                <tbody class="divide-y divide-line">
                                    @foreach ($accounts as $i => $row)
                                        <tr wire:key="coa-{{ $i }}-{{ $row['system_key'] ?? $row['code'] }}">
                                            <td class="px-3 py-1"><input wire:model="accounts.{{ $i }}.code" aria-label="{{ __('Code') }}" class="w-24 rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong"></td>
                                            <td class="px-3 py-1"><input wire:model="accounts.{{ $i }}.name" aria-label="{{ __('Name') }}" class="w-full rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong"></td>
                                            <td class="px-3 py-1 text-muted">{{ __(ucfirst($row['type'])) }}</td>
                                            <td class="px-3 py-1 font-mono text-xs text-subtle">{{ $row['system_key'] ?? '' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @can('settings.edit') @unless ($readOnly) <x-button type="submit">{{ __('Apply chart of accounts') }}</x-button> @endunless @endcan
                    </form>
                @endif
            @else
                <div class="flex flex-wrap gap-2">
                    @if ($steps[$step][2] && \Illuminate\Support\Facades\Route::has($steps[$step][2]))
                        <x-button variant="secondary" :href="route($steps[$step][2])">{{ __('Open :screen', ['screen' => __($steps[$step][0])]) }}</x-button>
                    @endif
                    @can('settings.edit') @unless ($readOnly || $step === 'opening')
                        <x-button wire:click="markDone('{{ $step }}')">{{ $status[$step] ? __('Done') : __('Mark as done') }}</x-button>
                    @endunless @endcan
                </div>
                @if ($step === 'opening')
                    <p class="mt-3 text-xs text-subtle">{{ __('This step is done when go-live is locked on the Opening Balances screen; setup then becomes read-only.') }}</p>
                @endif
            @endif
        </x-card>
    </div>
</div>
