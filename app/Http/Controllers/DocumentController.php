<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Receipt;
use App\Services\Documents\DocumentStore;
use App\Services\Documents\ReceiptPdf;
use Illuminate\Http\Response;
use JsonException;

/**
 * Único caminho para um arquivo: o disco é privado e a rota passa pela política.
 */
final class DocumentController
{
    public function show(Document $document, DocumentStore $documentStore): Response
    {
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
    public function receipt(Receipt $receipt, ReceiptPdf $receiptPdf): Response
    {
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
