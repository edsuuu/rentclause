<x-layouts.area title="Cobranças" area="landlord">
    <x-slot:actions>
        <a class="button button-plain" href="{{ route('landlord.payment-account') }}"><x-icon.wallet /> Conta de recebimento</a>
    </x-slot:actions>
    <livewire:landlord.billing.index />
</x-layouts.area>
