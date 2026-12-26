<x-layouts.area title="Aluguel de {{ request()->route('charge')->competenceLabel() }}" area="tenant">
    <x-slot:actions>
        <a href="{{ route('tenant.charges') }}">Ver o histórico</a>
    </x-slot:actions>
    <livewire:tenant.billing.show :charge="request()->route('charge')" />
</x-layouts.area>
