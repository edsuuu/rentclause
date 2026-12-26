<x-layouts.area title="Cobrança de {{ request()->route('charge')->competenceLabel() }}" area="landlord">
    <x-slot:actions>
        <a href="{{ route('landlord.charges') }}">Todas as cobranças</a>
    </x-slot:actions>
    <livewire:landlord.billing.show :charge="request()->route('charge')" />
</x-layouts.area>
