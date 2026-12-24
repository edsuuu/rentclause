<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\Document;
use App\Models\Lease;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Arquivo gravado uma vez no disco privado, com o SHA-256 dele no banco.
 */
final class DocumentStore
{
    public function put(Lease $lease, string $kind, string $contents): Document
    {
        $path = "leases/{$lease->id}/{$kind}-".Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $contents);

        return Document::query()->create([
            'lease_id' => $lease->id,
            'kind' => $kind,
            'path' => $path,
            'sha256' => hash('sha256', $contents),
        ]);
    }

    public function read(Document $document): string
    {
        $contents = (string) Storage::disk('local')->get($document->path);
        if (! hash_equals($document->sha256, hash('sha256', $contents))) {
            throw new RuntimeException("O arquivo do documento {$document->id} não confere com o hash gravado.");
        }

        return $contents;
    }
}
