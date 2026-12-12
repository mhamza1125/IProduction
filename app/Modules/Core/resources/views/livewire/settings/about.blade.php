<div>
    <x-page-header title="{{ __('Settings') }}" description="{{ __('Version, licence and what changed.') }}" />
    @include('core::settings-tabs')

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card title="{{ __('Installation') }}">
            <dl class="grid grid-cols-3 gap-2 text-sm">
                <dt class="text-subtle">{{ __('Version') }}</dt><dd class="col-span-2 font-mono" data-version>{{ $version }}</dd>
                <dt class="text-subtle">{{ __('Installation id') }}</dt><dd class="col-span-2 break-all font-mono">{{ $installationId }}</dd>
                <dt class="text-subtle">{{ __('Edition') }}</dt><dd class="col-span-2">{{ modules()->editionLabel() }}</dd>
            </dl>
        </x-card>

        <x-card title="{{ __('Licence') }}">
            @if ($license)
                <dl class="grid grid-cols-3 gap-2 text-sm">
                    <dt class="text-subtle">{{ __('Licence') }}</dt><dd class="col-span-2">{{ $license->licenseId }}</dd>
                    <dt class="text-subtle">{{ __('Licensed to') }}</dt><dd class="col-span-2">{{ $license->company }}</dd>
                    <dt class="text-subtle">{{ __('Users') }}</dt><dd class="col-span-2">{{ $license->userLimit ?? __('Unlimited') }}</dd>
                    <dt class="text-subtle">{{ __('Support and updates') }}</dt>
                    <dd class="col-span-2">
                        @if ($license->supportUntil === null) {{ __('No end date') }}
                        @else @date($license->supportUntil)
                            @unless ($license->supportActive()) <span class="text-warning">{{ __('ended: the system keeps working; renew to install updates.') }}</span> @endunless
                        @endif
                    </dd>
                </dl>
            @else
                <p class="text-sm text-muted">{{ __('No licence installed: all modules run and update packages cannot be installed.') }}</p>
                @if ($licenseError)<p class="mt-2 text-sm text-danger">{{ __('The installed licence file is not valid') }}: {{ $licenseError }}</p>@endif
            @endif
            @can('settings.edit')
                <form wire:submit="installLicense" class="mt-4 flex flex-wrap items-end gap-3">
<x-form-errors :for="['licenseFile']" />
                    <div>
                        <label for="license-file" class="block text-sm font-medium text-muted">{{ __('Install a licence file') }}</label>
                        <input id="license-file" type="file" wire:model="licenseFile" accept=".json,application/json" class="mt-1 text-sm">
                        @error('licenseFile')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                    <x-button type="submit" size="sm">{{ __('Install') }}</x-button>
                </form>
            @endcan
        </x-card>
    </div>

    <x-card title="{{ __('Changelog') }}" class="mt-6">
        <div class="space-y-2 text-sm text-fg [&_h1]:hidden [&_h2]:mt-4 [&_h2]:font-semibold [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5 [&_code]:font-mono">{!! $changelog !!}</div>
    </x-card>
</div>
