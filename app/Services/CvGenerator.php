<?php

namespace App\Services;

/**
 * CV Generator Service
 * 
 * Orchestrates the complete CV generation pipeline:
 * 1. Extract structured data from raw CV
 * 2. Paraphrase sections using AI
 * 3. Replace placeholders in template
 * 4. Export to PDF
 */
class CvGenerator
{
    public function __construct(
        private CvExtractor $extractor,
        private CvParaphraser $paraphraser,
        private CvPlaceholderReplacer $placeholderReplacer,
        private CvPdfExporter $pdfExporter
    ) {}

    /**
     * Generate CV for a specific profile
     * 
     * @param string $profileKey Profile key from config/cv.php
     * @param bool $exportPdf Whether to export as PDF (default: true)
     * @return array Generated file paths ['docx' => string, 'pdf' => string|null]
     * @throws \RuntimeException If generation fails
     */
    public function generateForProfile(string $profileKey, bool $exportPdf = true): array
    {
        $profile = $this->getProfile($profileKey);
        $baseTemplate = config('cv.base_template');

        if (!file_exists($baseTemplate)) {
            throw new \RuntimeException("Base template not found: {$baseTemplate}");
        }

        if (!file_exists($profile['source'])) {
            throw new \RuntimeException("Source CV file not found: {$profile['source']}");
        }

        // Step 1: Extract structured data from raw CV
        $cvData = $this->extractor->extract($profile['source']);

        // Step 2: Paraphrase sections using AI
        $cvData = $this->paraphraseCvData($cvData);

        // Step 3: Build placeholder data
        $placeholderData = $this->placeholderReplacer->buildPlaceholderData($cvData);

        // Step 4: Replace placeholders in template
        $outputDir = $profile['output_dir'];
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }

        $docxFileName = $this->generateFileName($cvData['name'] ?? $profileKey, 'docx');
        $docxPath = $outputDir . DIRECTORY_SEPARATOR . $docxFileName;
        
        $this->placeholderReplacer->replace($baseTemplate, $placeholderData, $docxPath);

        $result = ['docx' => $docxPath];

        // Step 5: Export to PDF if requested
        if ($exportPdf && config('cv.pdf.enabled', true)) {
            $pdfFileName = $this->generateFileName($cvData['name'] ?? $profileKey, 'pdf');
            $pdfPath = $outputDir . DIRECTORY_SEPARATOR . $pdfFileName;
            
            $this->pdfExporter->export($docxPath, $pdfPath);
            $result['pdf'] = $pdfPath;
        }

        return $result;
    }

    /**
     * Get profile configuration
     * 
     * @param string $profileKey
     * @return array Profile configuration
     * @throws \RuntimeException If profile not found
     */
    private function getProfile(string $profileKey): array
    {
        $profiles = config('cv.profiles', []);

        if (!isset($profiles[$profileKey])) {
            throw new \RuntimeException("Profile '{$profileKey}' not found in config/cv.php");
        }

        return $profiles[$profileKey];
    }

    /**
     * Paraphrase all CV data sections
     * 
     * @param array $cvData Structured CV data
     * @return array Paraphrased CV data
     */
    private function paraphraseCvData(array $cvData): array
    {
        // Paraphrase summary
        if (!empty($cvData['summary'])) {
            $cvData['summary'] = $this->paraphraser->paraphraseSummary($cvData['summary']);
        }

        // Paraphrase experience
        if (!empty($cvData['experience'])) {
            $cvData['experience'] = $this->paraphraser->paraphraseExperience($cvData['experience']);
        }

        // Paraphrase education
        if (!empty($cvData['education'])) {
            $cvData['education'] = $this->paraphraser->paraphraseEducation($cvData['education']);
        }

        // Paraphrase skills
        if (!empty($cvData['skills'])) {
            $skillsText = $this->paraphraser->paraphraseSkills($cvData['skills']);
            $cvData['skills'] = is_array($cvData['skills']) 
                ? explode(', ', $skillsText) 
                : $skillsText;
        }

        return $cvData;
    }

    /**
     * Generate safe filename from name
     * 
     * @param string $name Person's name
     * @param string $extension File extension
     * @return string Safe filename
     */
    private function generateFileName(string $name, string $extension): string
    {
        $name = preg_replace('/[^a-zA-Z0-9\s\-_]/', '', $name);
        $name = preg_replace('/\s+/', '_', trim($name));
        $name = $name !== '' ? $name : 'CV';
        
        return $name . '.' . ltrim($extension, '.');
    }
}

