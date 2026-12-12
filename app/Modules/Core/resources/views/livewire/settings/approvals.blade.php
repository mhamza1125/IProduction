<div>
    <x-page-header :title="__('Settings')" :description="__('Choose which documents must be approved before they can be posted, and who must also approve large amounts.')" />
    @include('core::settings-tabs')

    <form wire:submit="save" data-save-shortcut class="max-w-4xl">
<x-form-errors />
        <x-card :padding="false">
            <x-table :empty="__('No document types yet. They appear here as modules are added.')">
                <x-slot:head>
                    <x-table.th>{{ __('Document') }}</x-table.th>
                    <x-table.th align="center">{{ __('Requires approval') }}</x-table.th>
                    <x-table.th>{{ __('Further approval above an amount (:currency)', ['currency' => base_currency()]) }}</x-table.th>
                </x-slot:head>
                @foreach ($types as $key => $type)
                    <tr wire:key="type-{{ $key }}">
                        <x-table.td>{{ $type->label }}</x-table.td>
                        <x-table.td align="center">
                            <input type="checkbox" wire:model="required.{{ $key }}" aria-label="{{ $type->label }} requires approval"
                                   class="size-4 rounded border-line-strong text-brand-600 focus:ring-brand-600 bg-surface">
                        </x-table.td>
                        <x-table.td>
                            @if (in_array($key, $amountTypes, true))
                                <div class="space-y-1">
                                    @foreach ($levels[$key] ?? [] as $i => $level)
                                        <div class="flex flex-wrap items-center gap-1" wire:key="lvl-{{ $key }}-{{ $i }}">
                                            <span class="text-xs text-subtle">{{ __('Level :n above', ['n' => $i + 2]) }}</span>
                                            <input wire:model="levels.{{ $key }}.{{ $i }}.min_amount" inputmode="decimal" aria-label="{{ __('Amount') }}" class="w-28 rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong">
                                            <input wire:model="levels.{{ $key }}.{{ $i }}.label" aria-label="{{ __('Name') }}" class="w-36 rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong">
                                            <select wire:model="levels.{{ $key }}.{{ $i }}.permission" aria-label="{{ __('Permission') }}" class="w-56 rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong">
                                                @foreach ($permissions as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                                            </select>
                                            <x-button size="sm" variant="ghost" icon="trash" wire:click="removeLevel('{{ $key }}', {{ $i }})" aria-label="{{ __('Remove level') }}" />
                                        </div>
                                    @endforeach
                                    @error("levels.$key")<p class="text-xs text-danger">{{ $message }}</p>@enderror
                                    @can('settings.edit')
                                        <button type="button" wire:click="addLevel('{{ $key }}')" class="text-xs text-link hover:underline">{{ __('Add level') }}</button>
                                    @endcan
                                </div>
                            @else
                                <span class="text-xs text-subtle">{{ __('No amount') }}</span>
                            @endif
                        </x-table.td>
                    </tr>
                @endforeach
            </x-table>
            @can('settings.edit')
                <x-slot:footer><x-button type="submit">{{ __('Save') }}</x-button></x-slot:footer>
            @endcan
        </x-card>
        <p class="mt-3 text-sm text-subtle">{{ __('Level 1 is the approval above, for any amount. Each further level applies when the amount in base currency is above its amount (foreign currency at the latest exchange rate; without a rate every level applies), and must be given by a different user with its permission. If an approved document\'s amount goes up, it goes back for approval.') }}</p>
    </form>
</div>
