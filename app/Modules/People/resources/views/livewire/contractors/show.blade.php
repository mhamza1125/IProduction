<x-people::profile :record="$contractor" resource="contractors"
                   :edit-route="route('people.contractors.edit', $contractor)" :index-route="route('people.contractors.index')">
    <x-slot:details>
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-people::detail :label="__('Code')" :value="$contractor->code" />
            <x-people::detail :label="__('Contact person')" :value="$contractor->contact_person" />
            @foreach (regional()->pack()->taxIdFields('contractor') as $field)<x-people::detail :label="$field->label" :value="$contractor->tax_ids[$field->key] ?? null" />@endforeach
            <x-people::detail :label="__('Phone')" :value="$contractor->phone" />
            <x-people::detail :label="__('Kind')" :value="\App\Modules\People\Models\Contractor::KINDS[$contractor->kind] ?? $contractor->kind" />
            @if ($team->isNotEmpty())
                <x-people::detail :label="__('Team (paid through this contractor)')" :value="$team->join(', ')" />
            @endif
            <x-people::detail :label="__('Work types')" :value="implode(', ', $contractor->work_types ?? [])" class="sm:col-span-2" />
            <x-people::detail :label="__('Address')" :value="$contractor->address" class="sm:col-span-2" />
            <x-people::detail :label="__('Notes')" :value="$contractor->notes" class="sm:col-span-2 lg:col-span-3" />
        </dl>
    </x-slot:details>
    <x-slot:side>
        @if ($linkedVendor)
            <x-card :title="__('Also a vendor')">
                <a href="{{ route('people.vendors.show', $linkedVendor) }}" wire:navigate class="text-sm text-link hover:underline">{{ $linkedVendor->label() }}</a>
            </x-card>
        @endif
    </x-slot:side>
</x-people::profile>
