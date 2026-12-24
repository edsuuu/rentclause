<?php

declare(strict_types=1);

namespace App\Services\Documents;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\View;
use RuntimeException;

/**
 * Sem rede, sem PHP e sem arquivo de fora do modelo.
 */
final class PdfRenderer
{
    public function render(View $view): string
    {
        $dompdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'fontCache' => storage_path('framework/cache'),
            'tempDir' => storage_path('framework/cache'),
        ]));
        $dompdf->setPaper('A4');
        $dompdf->loadHtml($view->render(), 'UTF-8');
        $dompdf->render();

        $contents = (string) $dompdf->output();
        if (! str_starts_with($contents, '%PDF-')) {
            throw new RuntimeException('O PDF saiu vazio.');
        }

        return $contents;
    }
}
