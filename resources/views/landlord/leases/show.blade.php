<x-layouts.area title="Contrato" area="landlord">
    <livewire:leases.show :lease="request()->route('lease')" :number="request()->route('number')" />
</x-layouts.area>
