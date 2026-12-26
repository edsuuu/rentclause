<?php

declare(strict_types=1);

namespace App\Services\Properties;

use App\Exceptions\PhotoException;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Services\Photos\PhotoStore;
use Throwable;

final class StorePropertyPhoto
{
    public const int MAX_PHOTOS = 12;

    public function __construct(private readonly PhotoStore $photoStore) {}

    /**
     * @throws PhotoException
     * @throws Throwable
     */
    public function store(Property $property, string $contents): PropertyPhoto
    {
        if ($property->photos()->count() >= self::MAX_PHOTOS) {
            throw new PhotoException('Cada imóvel guarda até '.self::MAX_PHOTOS.' fotos. Apague uma para enviar outra.');
        }

        return $this->photoStore->store("properties/{$property->id}", $contents, fn (array $photo): PropertyPhoto => $property->photos()->create([
            'path' => $photo['path'],
            'width' => $photo['width'],
            'height' => $photo['height'],
        ]));
    }
}
