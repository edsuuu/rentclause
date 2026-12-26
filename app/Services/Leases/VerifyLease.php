<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\ContentHash;
use App\Domain\LeaseVersionStatus;
use App\Models\Document;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Services\Documents\DocumentStore;
use JsonException;
use RuntimeException;

/**
 * Confere o que está guardado: o conteúdo de cada versão enviada, o que cada pessoa assinou e os arquivos.
 */
final class VerifyLease
{
    public function __construct(private readonly DocumentStore $documentStore) {}

    /**
     * @return array<int, array{subject: string, check: string, is_ok: bool}>
     *
     * @throws JsonException
     */
    public function verify(Lease $lease): array
    {
        $results = [];
        foreach ($lease->versions()->whereNotNull('content_sha256')->with('signatures')->get() as $version) {
            $subject = "{$version->kind->label()}, versão {$version->number}";
            $results[] = ['subject' => $subject, 'check' => 'conteúdo confere com o SHA-256 travado', 'is_ok' => ContentHash::ofJson($version->content) === $version->content_sha256];
            foreach ($version->signatures as $signature) {
                $results[] = ['subject' => $subject, 'check' => "{$signature->role->label()} assinou este conteúdo", 'is_ok' => $signature->content_sha256 === $version->content_sha256];
            }

            if ($version->status === LeaseVersionStatus::Signed) {
                $results[] = ['subject' => $subject, 'check' => 'todas as assinaturas e o arquivo estão presentes', 'is_ok' => $this->isComplete($version)];
            }
        }

        foreach (Document::query()->where('lease_id', $lease->id)->orderBy('id')->get() as $document) {
            $results[] = ['subject' => "Arquivo {$document->id} ({$document->kind})", 'check' => 'arquivo confere com o SHA-256 gravado', 'is_ok' => $this->isIntact($document)];
        }

        return $results;
    }

    /**
     * @throws JsonException
     */
    private function isComplete(LeaseVersion $version): bool
    {
        $missing = array_diff(array_keys($version->signatories()), $version->signatures->pluck('user_id')->all());

        return empty($missing) && ! is_null($version->document_id);
    }

    private function isIntact(Document $document): bool
    {
        try {
            $this->documentStore->read($document);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }
}
