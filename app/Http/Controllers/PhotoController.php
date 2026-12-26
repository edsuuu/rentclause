<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\DocumentKind;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\MaintenanceMessage;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\User;
use App\Services\Access\RecordAccess;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Único caminho para uma foto. Ela é buscada pelo dono, que já passou pela política: número de foto de outro
 * imóvel, vistoria ou chamado dá 404.
 */
final class PhotoController
{
    public function __construct(private readonly RecordAccess $recordAccess) {}

    public function property(#[CurrentUser] User $user, Property $property, int $photo): StreamedResponse
    {
        /** @var PropertyPhoto $propertyPhoto */
        $propertyPhoto = $property->photos()->findOrFail($photo);
        $this->recordAccess->add($user, DocumentKind::PropertyPhoto, $propertyPhoto->id);

        return $this->jpeg($propertyPhoto->path, "imovel-{$property->id}-{$photo}.jpg");
    }

    public function inspection(#[CurrentUser] User $user, Inspection $inspection, int $photo): StreamedResponse
    {
        $inspectionPhoto = InspectionPhoto::query()->whereRelation('room', 'inspection_id', $inspection->id)->findOrFail($photo);
        $this->recordAccess->add($user, DocumentKind::InspectionPhoto, $inspectionPhoto->id);

        return $this->jpeg($inspectionPhoto->path, "vistoria-{$inspection->id}-{$photo}.jpg");
    }

    public function maintenance(#[CurrentUser] User $user, MaintenanceRequest $maintenanceRequest, int $message): StreamedResponse
    {
        /** @var MaintenanceMessage $maintenanceMessage */
        $maintenanceMessage = $maintenanceRequest->messages()->whereNotNull('photo_path')->findOrFail($message);
        $this->recordAccess->add($user, DocumentKind::MaintenancePhoto, $maintenanceMessage->id);

        return $this->jpeg((string) $maintenanceMessage->photo_path, "chamado-{$maintenanceRequest->id}-{$message}.jpg");
    }

    private function jpeg(string $path, string $name): StreamedResponse
    {
        return Storage::disk('local')->response($path, $name, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
