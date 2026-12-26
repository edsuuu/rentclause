<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\PropertyPhoto;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PropertyPhotoController
{
    /**
     * A foto é buscada pelo imóvel, que já passou pela política: número de foto de outro imóvel dá 404.
     */
    public function __invoke(Property $property, int $photo): StreamedResponse
    {
        /** @var PropertyPhoto $propertyPhoto */
        $propertyPhoto = $property->photos()->findOrFail($photo);

        return Storage::disk('local')->response($propertyPhoto->path, "imovel-{$property->id}-{$photo}.jpg", [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
