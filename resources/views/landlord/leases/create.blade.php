<x-layouts.area title="Novo contrato" area="landlord">
    <livewire:landlord.leases.form :property-id="(string) request()->integer('imovel', 0) ?: ''" />
</x-layouts.area>
