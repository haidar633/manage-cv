<?php
namespace App\Services\Extractors;

class DocxExtractor {
    public function extract(string $path): string
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) === true) {
            $xml = $zip->getFromName('word/document.xml') ?: '';
            $zip->close();
            $text = preg_replace('/<w:p[^>]*>/', "\n", $xml);
            $text = strip_tags($text);
            return html_entity_decode($text);
        }
        return '';
    }
}
