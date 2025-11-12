<?php
namespace App\Services\Extractors;

use Smalot\PdfParser\Parser;
use Spatie\PdfToText\Exceptions\BinaryNotFoundException;
use Spatie\PdfToText\Pdf;

class PdfExtractor {
    private Parser $parser;

    public function __construct(Parser $parser)
    {
        $this->parser = $parser;

        if ($binary = config('services.pdftotext.binary')) {
            Pdf::setPdfToTextBinary($binary);
        }
    }

    public function extract(string $path): string
    {
        try {
            $txt = trim(Pdf::getText($path));
            if ($txt !== '') {
                return $txt;
            }
        } catch (BinaryNotFoundException) {
            // will fallback below
        }

        $pdf = $this->parser->parseFile($path);
        return trim($pdf->getText()) ?: '';
    }
}
