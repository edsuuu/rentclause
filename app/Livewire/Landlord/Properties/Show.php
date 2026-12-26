<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Properties;

use App\Exceptions\PhotoException;
use App\Models\Lease;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Services\Properties\StorePropertyPhoto;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

final class Show extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $propertyId;

    /** @var array<int, TemporaryUploadedFile> */
    public array $uploads = [];

    public string $uploaded = '';

    public function mount(Property $property): void
    {
        $this->propertyId = $property->id;
        $this->property();
    }

    /**
     * Cada foto é gravada assim que chega. A recusada não derruba as outras.
     *
     * @throws Throwable
     */
    public function updatedUploads(StorePropertyPhoto $storePropertyPhoto): void
    {
        $property = $this->property();
        $this->resetErrorBag();
        $storedCount = 0;

        foreach ($this->uploads as $upload) {
            try {
                $storePropertyPhoto->store($property, (string) $upload->get());
                $storedCount++;
            } catch (PhotoException $exception) {
                $this->addError('uploads', "{$upload->getClientOriginalName()}: {$exception->getMessage()}");
            } finally {
                $upload->delete();
            }
        }

        $this->reset('uploads');
        $this->uploaded = match ($storedCount) {
            0 => '',
            1 => 'Foto guardada.',
            default => "{$storedCount} fotos guardadas.",
        };
    }

    public function removePhoto(int $photoId): void
    {
        /** @var PropertyPhoto $photo */
        $photo = $this->property()->photos()->findOrFail($photoId);
        $photo->delete();
        Storage::disk('local')->delete($photo->path);
        $this->uploaded = 'Foto apagada.';
    }

    private function property(): Property
    {
        return Property::query()->where('landlord_id', Auth::id())->findOrFail($this->propertyId);
    }

    public function render(): View
    {
        $property = $this->property()->load(['photos', 'leases.tenant']);

        return view('livewire.landlord.properties.show', [
            'property' => $property,
            'address' => $property->address(),
            'photos' => $property->photos->map(fn (PropertyPhoto $photo): array => [
                'id' => $photo->id,
                'url' => route('landlord.properties.photo', [$property->id, $photo->id]),
                'width' => $photo->width,
                'height' => $photo->height,
            ])->all(),
            'canAddPhoto' => $property->photos->count() < StorePropertyPhoto::MAX_PHOTOS,
            'maxPhotos' => StorePropertyPhoto::MAX_PHOTOS,
            'leases' => $property->leases->map(fn (Lease $lease): array => [
                'id' => $lease->id,
                'tenant' => $lease->tenant?->name,
                'period' => "{$lease->starts_on->format('d/m/Y')} a {$lease->ends_on->format('d/m/Y')}",
                'status' => $lease->status->label(),
            ])->all(),
        ]);
    }
}
