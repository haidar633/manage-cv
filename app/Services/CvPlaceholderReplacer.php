<?php

namespace App\Services;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\TemplateProcessor;

/**
 * CV Placeholder Replacer Service
 * 
 * Handles replacement of placeholders in DOCX templates.
 * Uses PHPWord TemplateProcessor for placeholder replacement.
 */
class CvPlaceholderReplacer
{
    /**
     * Replace placeholders in a DOCX template
     * 
     * @param string $templatePath Path to the template DOCX file
     * @param array $data Data array with placeholder => value mappings
     * @param string $outputPath Path where the filled template will be saved
     * @return string Path to the output file
     * @throws \RuntimeException If template cannot be processed
     */
    public function replace(string $templatePath, array $data, string $outputPath): string
    {
        if (!file_exists($templatePath)) {
            throw new \RuntimeException("Template file not found: {$templatePath}");
        }

        try {
            $template = new TemplateProcessor($templatePath);
            
            // Replace simple placeholders
            foreach ($data as $key => $value) {
                if (is_string($value) || is_numeric($value)) {
                    $template->setValue($key, (string) $value);
                } elseif (is_array($value)) {
                    // Handle array values (for complex sections)
                    $this->replaceArrayValue($template, $key, $value);
                }
            }

            // Ensure output directory exists
            $outputDir = dirname($outputPath);
            if (!is_dir($outputDir)) {
                mkdir($outputDir, 0775, true);
            }

            $template->saveAs($outputPath);

            return $outputPath;
        } catch (\Throwable $e) {
            throw new \RuntimeException("Failed to process template: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Replace array values in template
     * 
     * @param TemplateProcessor $template
     * @param string $key Placeholder key
     * @param array $value Array of values
     */
    private function replaceArrayValue(TemplateProcessor $template, string $key, array $value): void
    {
        // For now, convert arrays to strings
        // PHPWord TemplateProcessor can handle cloneBlock/cloneRow for repeated sections
        // but for simplicity, we'll convert to formatted strings
        
        if (empty($value)) {
            $template->setValue($key, '');
            return;
        }

        // Handle different array structures
        if (isset($value[0]) && is_array($value[0])) {
            // Array of arrays (e.g., experience entries)
            $formatted = $this->formatComplexArray($value);
        } else {
            // Simple array (e.g., skills list)
            $formatted = implode(', ', array_filter($value));
        }

        $template->setValue($key, $formatted);
    }

    /**
     * Format complex array structures for template
     * 
     * @param array $items Array of structured items
     * @return string Formatted string
     */
    private function formatComplexArray(array $items): string
    {
        $formatted = [];
        
        foreach ($items as $item) {
            if (is_array($item)) {
                $parts = array_filter($item);
                $formatted[] = implode(' | ', $parts);
            } else {
                $formatted[] = (string) $item;
            }
        }

        return implode("\n", $formatted);
    }

    /**
     * Build placeholder data array from structured CV data
     * 
     * @param array $cvData Structured CV data from CvExtractor
     * @return array Placeholder => value mappings
     */
    public function buildPlaceholderData(array $cvData): array
    {
        $placeholders = config('cv.placeholders', []);
        $data = [];

        // Basic fields
        $data[$placeholders['name']] = $cvData['name'] ?? '';
        $data[$placeholders['title']] = $cvData['title'] ?? '';
        $data[$placeholders['address']] = $cvData['contact']['address'] ?? '';
        $data[$placeholders['phone']] = $cvData['contact']['phone'] ?? '';
        $data[$placeholders['email']] = $cvData['contact']['email'] ?? '';
        $data[$placeholders['linkedin']] = $cvData['contact']['linkedin'] ?? '';
        $data[$placeholders['website']] = $cvData['contact']['website'] ?? '';
        $data[$placeholders['nationality']] = $cvData['contact']['nationality'] ?? '';
        $data[$placeholders['visa']] = $cvData['contact']['visa'] ?? '';
        $data[$placeholders['summary']] = $cvData['summary'] ?? '';

        // Experience entries
        $experience = $cvData['experience'] ?? [];
        foreach ($experience as $index => $exp) {
            $num = $index + 1;
            $data[str_replace('%d', $num, $placeholders['experience']) . '_TITLE'] = $exp['title'] ?? '';
            $data[str_replace('%d', $num, $placeholders['experience']) . '_COMPANY'] = $exp['company'] ?? '';
            $data[str_replace('%d', $num, $placeholders['experience']) . '_DATES'] = $exp['dates'] ?? '';
            $data[str_replace('%d', $num, $placeholders['experience']) . '_LOCATION'] = $exp['location'] ?? '';
            $data[str_replace('%d', $num, $placeholders['experience']) . '_BULLETS'] = implode("\n", $exp['bullets'] ?? []);
        }

        // Education entries
        $education = $cvData['education'] ?? [];
        foreach ($education as $index => $edu) {
            $num = $index + 1;
            $data[str_replace('%d', $num, $placeholders['education']) . '_DEGREE'] = $edu['degree'] ?? '';
            $data[str_replace('%d', $num, $placeholders['education']) . '_INSTITUTION'] = $edu['institution'] ?? '';
            $data[str_replace('%d', $num, $placeholders['education']) . '_DATES'] = $edu['dates'] ?? '';
        }

        // Skills
        $skills = $cvData['skills'] ?? [];
        $data[$placeholders['skills']] = is_array($skills) ? implode(', ', $skills) : $skills;

        // Languages
        $languages = $cvData['languages'] ?? [];
        $data[$placeholders['languages']] = is_array($languages) ? implode(' | ', $languages) : $languages;

        // Certificates
        $certificates = $cvData['certificates'] ?? [];
        $data[$placeholders['certificates']] = is_array($certificates) ? implode("\n", $certificates) : $certificates;

        return $data;
    }
}

