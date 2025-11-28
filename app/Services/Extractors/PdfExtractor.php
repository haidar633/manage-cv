<?php
namespace App\Services\Extractors;

use Smalot\PdfParser\Parser;
use Spatie\PdfToText\Exceptions\BinaryNotFoundException;
use Spatie\PdfToText\Pdf;
use thiagoalessio\TesseractOCR\TesseractOCR;

class PdfExtractor {
    private Parser $parser;
    private string $lastError = '';

    public function __construct(Parser $parser)
    {
        $this->parser = $parser;

        if ($binary = config('services.pdftotext.binary')) {
            Pdf::setPdfToTextBinary($binary);
        }
    }

    public function extract(string $path): string
    {
        $this->lastError = '';

        try {
            $txt = trim(Pdf::getText($path));
            if ($txt !== '') {
                return $txt;
            }
            $this->lastError = 'No selectable text found via pdftotext.';
        } catch (BinaryNotFoundException $e) {
            $this->lastError = 'pdftotext binary not installed.';
        } catch (\Throwable $e) {
            $this->lastError = 'pdftotext error: ' . $e->getMessage();
        }

        try {
            $pdf = $this->parser->parseFile($path);
            $text = trim($pdf->getText()) ?: '';
            if ($text !== '') {
                $this->lastError = '';
                return $text;
            }
            $this->lastError = 'No selectable text found via PDF parser.';
        } catch (\Throwable $e) {
            $this->lastError = 'pdfparser error: ' . $e->getMessage();
        }

        $ocrText = $this->extractWithOcr($path);
        if ($ocrText !== '') {
            $this->lastError = '';
        } elseif ($this->lastError === '') {
            $this->lastError = 'OCR failed or was unavailable.';
        }

        return $ocrText;
    }

    public function getLastError(): string
    {
        return $this->lastError;
    }

    private function extractWithOcr(string $path): string
    {
        if (!extension_loaded('imagick')) {
            $this->lastError = 'OCR not available (Imagick extension missing).';
            return '';
        }

        $images = new \Imagick();
        try {
            $images->setResolution(300, 300);
            $images->readImage($path);
        } catch (\Throwable $e) {
            $this->lastError = 'Unable to rasterize PDF for OCR: ' . $e->getMessage();
            return '';
        }

        $collected = [];
        foreach ($images as $pageIndex => $page) {
            $tempPath = tempnam(sys_get_temp_dir(), 'ocr_page_') . '.png';
            try {
                /** @var \Imagick $page */
                $page->setImageFormat('png');
                $page->writeImage($tempPath);

                $ocr = new TesseractOCR($tempPath);
                $ocrText = trim($ocr->lang('eng')->run());
                if ($ocrText !== '') {
                    $collected[] = $ocrText;
                }
            } catch (\Throwable $e) {
                // keep going, but record the error for context
                $this->lastError = 'OCR failed on page ' . ($pageIndex + 1) . ': ' . $e->getMessage();
            } finally {
                if (is_file($tempPath)) {
                    @unlink($tempPath);
                }
            }
        }

        $images->clear();
        $images->destroy();

        if (!empty($collected)) {
            return trim(implode("\n\n", $collected));
        }

        if ($this->lastError === '' || str_starts_with($this->lastError, 'No selectable text')) {
            $this->lastError = 'OCR did not detect text in PDF.';
        }

        return '';
    }
}
