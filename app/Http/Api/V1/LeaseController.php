<?php

declare(strict_types=1);

namespace App\Http\Api\V1;

use App\Exceptions\LeaseException;
use App\Http\Controllers\DocumentController;
use App\Http\Requests\SignVersionRequest;
use App\Http\Resources\LeaseResource;
use App\Models\Document;
use App\Models\Lease;
use App\Models\User;
use App\Services\Documents\DocumentStore;
use App\Services\Leases\SignVersion;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use JsonException;

final class LeaseController
{
    private const array RELATIONS = ['latestVersion.signatures', 'terms'];

    public function index(#[CurrentUser] User $user): AnonymousResourceCollection
    {
        return LeaseResource::collection(Lease::query()->visibleTo($user)->with(self::RELATIONS)->orderByDesc('id')->paginate(50));
    }

    public function show(Lease $lease): LeaseResource
    {
        return new LeaseResource($lease->load(self::RELATIONS));
    }

    /**
     * O PDF da última versão assinada. Antes da última assinatura ele não existe.
     */
    public function pdf(#[CurrentUser] User $user, Lease $lease, DocumentStore $documentStore, DocumentController $documents): Response
    {
        $document = Document::query()->where('lease_id', $lease->id)->where('kind', 'contract')->latest('id')->firstOrFail();

        return $documents->show($user, $document, $documentStore);
    }

    /**
     * O número diz qual texto a pessoa leu: versão enviada não muda, e a corrigida ganha outro número.
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function sign(SignVersionRequest $request, #[CurrentUser] User $user, Lease $lease, int $number, SignVersion $signVersion): JsonResponse
    {
        $version = $lease->versions()->where('number', $number)->firstOrFail();
        $signVersion->sign($version, (string) $version->content_sha256, $user, $request->validated('password'), (string) $request->ip(), (string) $request->userAgent());

        return (new LeaseResource($lease->refresh()->load(self::RELATIONS)))->response()->setStatusCode(201);
    }
}
