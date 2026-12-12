<div>
    <x-page-header :title="__('Users')" :description="__('People who can sign in, and the roles that control what they can do.')">
        @can('users.create')
            <x-button :href="route('core.users.create')" icon="plus">{{ __('New user') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search name, email or username…')" :export="auth()->user()->can('users.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>
                <option value="active">{{ __('Active') }}</option>
                <option value="inactive">{{ __('Inactive') }}</option>
            </select>
        </x-table.toolbar>

        <x-table :empty="__('No users match your search.')">
            <x-slot:head>
                <x-table.th sortable="name" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Name') }}</x-table.th>
                <x-table.th sortable="email" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Email') }}</x-table.th>
                <x-table.th>{{ __('Roles') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
                <x-table.th sortable="last_login_at" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Last sign-in') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
            </x-slot:head>

            @foreach ($users as $user)
                <tr wire:key="user-{{ $user->id }}" class="hover:bg-hover">
                    <x-table.td class="font-medium text-fg">{{ $user->name }}</x-table.td>
                    <x-table.td>{{ $user->email }}</x-table.td>
                    <x-table.td>
                        <div class="flex flex-wrap gap-1">
                            @forelse ($user->roles as $role)
                                <x-badge color="blue">{{ $role->name }}</x-badge>
                            @empty
                                <span class="text-subtle">—</span>
                            @endforelse
                        </div>
                    </x-table.td>
                    <x-table.td>
                        <x-badge :color="$user->is_active ? 'green' : 'zinc'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-badge>
                    </x-table.td>
                    <x-table.td class="whitespace-nowrap text-subtle">{{ $user->last_login_at ? \App\Support\Format::datetime($user->last_login_at) : 'Never' }}</x-table.td>
                    <x-table.td align="right" class="whitespace-nowrap">
                        @can('users.edit')
                            <x-button variant="ghost" size="sm" :href="route('core.users.edit', $user)" icon="pencil">{{ __('Edit') }}</x-button>
                            @unless ($user->is(auth()->user()))
                                <x-button variant="ghost" size="sm" wire:click="toggleActive({{ $user->id }})"
                                          wire:confirm="{{ $user->is_active ? 'Deactivate' : 'Activate' }} {{ $user->name }}?">
                                    {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                                </x-button>
                            @endunless
                        @endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>

        @if ($users->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $users->links() }}</div>
        @endif
    </x-card>
</div>
