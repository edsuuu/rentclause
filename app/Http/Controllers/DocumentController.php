<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\DocumentKind;
use App\Models\Document;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Access\RecordAccess;
use App\Services\Documents\DocumentStore;
use App\Services\Documents\ReceiptPdf;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;
use JsonException;

/**
 * Único caminho para um arquivo: o disco é privado e a rota passa pela política.
 */
final class DocumentController
{
    public function __construct(private readonly RecordAccess $recordAccess) {}

    public function show(#[CurrentUser] User $user, Document $document, DocumentStore $documentStore): Response
    {
        $this->recordAccess->add($user, DocumentKind::Document, $document->id);
        $name = match ($document->kind) {
            'addendum' => 'aditivo',
            'adjustment' => 'reajuste',
            'termination' => 'acerto',
            default => 'contrato',
        };

        return $this->pdf($documentStore->read($document), "{$name}-{$document->lease_id}.pdf");
    }

    /**
     * @throws JsonException
     */
    public function receipt(#[CurrentUser] User $user, Receipt $receipt, ReceiptPdf $receiptPdf): Response
    {
        $this->recordAccess->add($user, DocumentKind::Receipt, $receipt->id);

        return $this->pdf($receiptPdf->render($receipt), "recibo-{$receipt->number}.pdf");
    }

    private function pdf(string $contents, string $name): Response
    {
        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$name}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
