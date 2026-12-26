<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Properties;

use App\Models\Property;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Form extends Component
{
    private const array STATES = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA',
        'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    #[Locked]
    public ?int $propertyId = null;

    public string $propertyName = '';

    public string $postalCode = '';

    public string $street = '';

    public string $streetNumber = '';

    public string $complement = '';

    public string $district = '';

    public string $city = '';

    public string $state = '';

    public function mount(?Property $property = null): void
    {
        if (is_null($property) || ! $property->exists) {
            return;
        }

        $this->propertyId = $this->ownProperty($property->id)->id;
        $this->propertyName = $property->name;
        $this->postalCode = (string) preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $property->postal_code);
        $this->street = $property->street;
        $this->streetNumber = $property->street_number;
        $this->complement = (string) $property->complement;
        $this->district = $property->district;
        $this->city = $property->city;
        $this->state = $property->state;
    }

    public function save(): void
    {
        foreach (['propertyName', 'postalCode', 'street', 'streetNumber', 'complement', 'district', 'city'] as $field) {
            $this->{$field} = mb_trim($this->{$field});
        }

        $this->validate();

        $values = [
            'name' => $this->propertyName,
            'postal_code' => str_replace('-', '', $this->postalCode),
            'street' => $this->street,
            'street_number' => $this->streetNumber,
            'complement' => $this->complement === '' ? null : $this->complement,
            'district' => $this->district,
            'city' => $this->city,
            'state' => $this->state,
        ];

        if (is_null($this->propertyId)) {
            $property = Property::query()->create([...$values, 'landlord_id' => Auth::id()]);
            session()->flash('status', 'Imóvel cadastrado. Agora envie as fotos.');
        } else {
            $property = $this->ownProperty($this->propertyId);
            $property->update($values);
            session()->flash('status', 'Imóvel salvo.');
        }

        $this->redirectRoute('landlord.properties.show', $property);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'propertyName' => ['required', 'string', 'max:80'],
            'postalCode' => ['required', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'street' => ['required', 'string', 'max:255'],
            'streetNumber' => ['required', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:80'],
            'district' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(self::STATES)],
        ];
    }

    private function ownProperty(int $id): Property
    {
        return Property::query()->where('landlord_id', Auth::id())->findOrFail($id);
    }

    public function render(): View
    {
        return view('livewire.landlord.properties.form', ['states' => self::STATES]);
    }
}
