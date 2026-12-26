<x-layouts.area title="Fiança" area="guarantor">
    @can('read', request()->route('lease'))
        <livewire:leases.show :lease="request()->route('lease')" :number="request()->route('number')" />
    @else
        <livewire:guarantor.declaration :lease="request()->route('lease')" />
    @endcan
</x-layouts.area>
