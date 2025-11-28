<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use PhpOffice\PhpWord\IOFactory;

/**
 * CV PDF Exporter Service
 * 
 * Converts DOCX files to PDF format.
 * Uses PHPWord to convert DOCX to HTML, then DomPDF to convert HTML to PDF.
 */
class CvPdfExporter
{
    /**
     * Convert DOCX file to PDF
     * 
     * @param string $docxPath Path to the DOCX file
     * @param string $outputPath Path where the PDF will be saved
     * @return string Path to the generated PDF file
     * @throws \RuntimeException If conversion fails
     */
    public function export(string $docxPath, string $outputPath): string
    {
        if (!file_exists($docxPath)) {
            throw new \RuntimeException("DOCX file not found: {$docxPath}");
        }

        try {
            // Load DOCX using PHPWord
            $phpWord = IOFactory::load($docxPath, 'Word2007');
            
            // Convert to HTML
            $htmlWriter = IOFactory::createWriter($phpWord, 'HTML');
            ob_start();
            $htmlWriter->save('php://output');
            $html = ob_get_clean();

            // Clean up HTML for better PDF rendering
            $html = $this->cleanHtml($html);

            // Ensure output directory exists
            $outputDir = dirname($outputPath);
            if (!is_dir($outputDir)) {
                mkdir($outputDir, 0775, true);
            }

            // Generate PDF using DomPDF
            $pdfOptions = config('cv.pdf.options', []);
            $pdf = DomPdf::loadHTML($html);
            $pdf->setOptions($pdfOptions);
            $pdf->save($outputPath);

            return $outputPath;
        } catch (\Throwable $e) {
            throw new \RuntimeException("Failed to convert DOCX to PDF: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Clean HTML for better PDF rendering
     * 
     * @param string $html Raw HTML from PHPWord
     * @return string Cleaned HTML
     */
    private function cleanHtml(string $html): string
    {
        // Remove PHPWord-specific styles that might cause issues
        $html = preg_replace('/style="[^"]*"/', '', $html);
        
        // Add basic styling for better PDF rendering
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body { font-family: Times New Roman, serif; font-size: 11pt; line-height: 1.5; }
            p { margin: 0.5em 0; }
            ul, ol { margin: 0.5em 0; padding-left: 2em; }
            table { border-collapse: collapse; width: 100%; }
            td, th { padding: 0.25em; }
        </style></head><body>' . $html . '</body></html>';

        return $html;
    }
}

