<div>
    <x-page-header :title="__('Contractors')" :description="'External businesses or people who take jobs. Contractor ledgers are in '.base_currency().'.'">
        @can('contractors.create')
            <x-button :href="route('people.contractors.create')" icon="plus">{{ __('New contractor') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search code, name, contact, work type…')" dates :export="auth()->user()->can('contractors.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="active">{{ __('Active') }}</option>
                <option value="inactive">{{ __('Inactive') }}</option>
                <option value="">{{ __('All') }}</option>
            </select>
            <select wire:model.live="kind" aria-label="{{ __('Kind') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('Contractors and makers') }}</option>
                @foreach (\App\Modules\People\Models\Contractor::KINDS as $k => $label) <option value="{{ $k }}">{{ $label }}</option> @endforeach
            </select>
        </x-table.toolbar>

        <x-table :empty="__('No contractors found.')">
            <x-slot:head>
                <x-table.th sortable="code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Code') }}</x-table.th>
                <x-table.th sortable="name" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Name') }}</x-table.th>
                <x-table.th>{{ __('Work types') }}</x-table.th>
                <x-table.th>{{ __('Contact') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($contractors as $c)
                <tr wire:key="c-{{ $c->id }}" class="hover:bg-hover">
                    <x-table.td class="font-mono"><a href="{{ route('people.contractors.show', $c) }}" wire:navigate class="text-link hover:underline">{{ $c->code }}</a></x-table.td>
                    <x-table.td class="font-medium">{{ $c->name }} @if ($c->isMaker())<x-badge color="blue">{{ __('Maker') }}</x-badge>@endif</x-table.td>
                    <x-table.td>
                        <div class="flex flex-wrap gap-1">
                            @foreach ($c->work_types ?? [] as $type) <x-badge>{{ $type }}</x-badge> @endforeach
                        </div>
                    </x-table.td>
                    <x-table.td class="text-subtle">{{ collect([$c->contact_person, $c->phone])->filter()->implode(' · ') }}</x-table.td>
                    <x-table.td><x-status :status="$c->is_active ? 'active' : 'inactive'" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($contractors->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $contractors->links() }}</div>
        @endif
    </x-card>
</div>
