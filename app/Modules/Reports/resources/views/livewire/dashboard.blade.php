<div>
    <x-page-header :title="__('Dashboard')" :description="'Welcome back, '.auth()->user()->name.'.'" />
    @can('settings.edit')
        @php($setup = app(\App\Modules\Core\Services\SetupWizard::class))
        @if (! $setup->readOnly() && ! $setup->complete())
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-surface px-4 py-3 text-sm shadow-sm ring-1 ring-line sm:px-6" data-setup-banner>
                <span>{{ __('Setup is not finished: :done of :total steps done.', ['done' => count(array_filter($setup->status())), 'total' => count($setup->status())]) }}</span>
                <a href="{{ route('core.setup') }}" wire:navigate class="font-medium text-link hover:underline">{{ __('Continue setup') }}</a>
            </div>
        @endif
    @endcan
    @if ($cards === [])
        <x-card><p class="text-sm text-muted">{{ __('Nothing to show yet for your role.') }}</p></x-card>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($cards as $c)
                <x-card>
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-xs font-medium uppercase tracking-wide text-subtle">{{ $c['title'] }}</p>
                        @if ($c['url']) <a href="{{ $c['url'] }}" wire:navigate class="text-xs text-link hover:underline">{{ __('Open') }}</a> @endif
                    </div>
                    <p @class(['mt-1 text-2xl font-semibold tracking-tight tabular', 'text-danger' => $c['alert'] ?? false])>{{ $c['value'] }}</p>
                    @if (! empty($c['detail']))<p class="mt-1 text-xs text-subtle">{{ $c['detail'] }}</p>@endif
                    @if (! empty($c['rows']))
                        <dl class="mt-3 space-y-1 text-sm">
                            @foreach ($c['rows'] as $i => $r)
                                <div class="flex justify-between gap-2"><dt class="truncate">@if (isset($c['links'][$i]))<a href="{{ $c['links'][$i] }}" wire:navigate class="text-link hover:underline">{{ $r[0] }}</a>@else{{ $r[0] }}@endif</dt><dd class="whitespace-nowrap tabular">{{ $r[1] }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </x-card>
            @endforeach
        </div>
    @endif
</div>
