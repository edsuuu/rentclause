<x-layouts.area title="Contrato" area="tenant">
    <livewire:leases.show :lease="request()->route('lease')" :number="request()->route('number')" />
</x-layouts.area>
