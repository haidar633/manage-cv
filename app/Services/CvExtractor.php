<?php

namespace App\Services;

use App\Services\Extractors\DocxExtractor;
use App\Services\Extractors\PdfExtractor;
use App\Services\Normalizer\CvNormalizer;

/**
 * CV Extractor Service
 * 
 * Extracts structured data from raw CV files (DOCX or PDF).
 * Returns a structured array suitable for templating.
 */
class CvExtractor
{
    public function __construct(
        private DocxExtractor $docxExtractor,
        private PdfExtractor $pdfExtractor,
        private CvNormalizer $normalizer
    ) {}

    /**
     * Extract structured data from a CV file
     * 
     * @param string $filePath Path to the CV file (DOCX or PDF)
     * @return array Structured CV data
     * @throws \RuntimeException If file cannot be read or extracted
     */
    public function extract(string $filePath): array
    {
        if (!file_exists($filePath)) {
            throw new \RuntimeException("CV file not found: {$filePath}");
        }

        // Determine file type and extract raw text
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $rawText = match ($extension) {
            'docx' => $this->docxExtractor->extract($filePath),
            'pdf' => $this->pdfExtractor->extract($filePath),
            default => throw new \RuntimeException("Unsupported file type: {$extension}"),
        };

        if (trim($rawText) === '') {
            throw new \RuntimeException("No text could be extracted from: {$filePath}");
        }

        // Normalize to structured format
        $structured = $this->normalizer->toStructured($rawText);

        // Transform to the format expected by the template system
        return $this->transformToTemplateFormat($structured);
    }

    /**
     * Transform normalized CV data to template format
     * 
     * @param array $structured Normalized CV data
     * @return array Template-ready CV data
     */
    private function transformToTemplateFormat(array $structured): array
    {
        $data = [
            'name' => $structured['full_name'] ?? '',
            'title' => $structured['headline'] ?? '',
            'contact' => [
                'address' => $structured['address'] ?? '',
                'phone' => $structured['phone'] ?? '',
                'email' => $structured['email'] ?? '',
                'linkedin' => $structured['linkedin'] ?? '',
                'website' => $structured['website'] ?? '',
                'nationality' => $structured['nationality'] ?? '',
                'visa' => $structured['visa'] ?? '',
            ],
            'summary' => $structured['summary'] ?? '',
            'experience' => $this->parseExperience($structured['experience'] ?? []),
            'education' => $this->parseEducation($structured['education'] ?? []),
            'skills' => $structured['skills'] ?? [],
            'languages' => $structured['languages'] ?? [],
            'certificates' => $structured['certificates'] ?? [],
        ];

        return $data;
    }

    /**
     * Parse experience entries into structured format
     * 
     * @param array $experienceLines Raw experience lines
     * @return array Structured experience entries
     */
    private function parseExperience(array $experienceLines): array
    {
        $experiences = [];
        $currentExp = null;

        foreach ($experienceLines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            // Check if this line is a new experience entry (contains job title/company)
            // Pattern: "Job Title at Company" or "Job Title - Company" or "Company - Job Title"
            if (preg_match('/^(.+?)\s+(?:at|@|–|-)\s+(.+?)(?:\s+(\d{4}.*?))?$/i', $line, $match)) {
                // Save previous experience if exists
                if ($currentExp !== null) {
                    $experiences[] = $currentExp;
                }

                // Start new experience
                $currentExp = [
                    'title' => trim($match[1]),
                    'company' => trim($match[2]),
                    'dates' => isset($match[3]) ? trim($match[3]) : '',
                    'location' => '',
                    'bullets' => [],
                ];
            }
            // Check if line contains dates (YYYY - YYYY or YYYY - Present)
            elseif (preg_match('/^(\d{4})\s*(?:–|-|to)\s*(\d{4}|Present|Now)$/i', $line, $match)) {
                if ($currentExp !== null) {
                    $currentExp['dates'] = trim($match[1] . ' – ' . $match[2]);
                }
            }
            // Check if line contains location
            elseif (preg_match('/^([A-Z][a-z]+(?:\s+[A-Z][a-z]+)*,\s*[A-Z]{2,})$/u', $line)) {
                if ($currentExp !== null) {
                    $currentExp['location'] = $line;
                }
            }
            // Otherwise, treat as bullet point
            else {
                if ($currentExp !== null) {
                    // Remove existing bullet markers
                    $bullet = preg_replace('/^[\s•\-\*\+\.]+\s*/u', '', $line);
                    if ($bullet !== '') {
                        $currentExp['bullets'][] = $bullet;
                    }
                } else {
                    // If no current experience, create one with this as title
                    $currentExp = [
                        'title' => $line,
                        'company' => '',
                        'dates' => '',
                        'location' => '',
                        'bullets' => [],
                    ];
                }
            }
        }

        // Add last experience
        if ($currentExp !== null) {
            $experiences[] = $currentExp;
        }

        // If no structured experiences found, create simple entries from lines
        if (empty($experiences)) {
            foreach ($experienceLines as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $experiences[] = [
                        'title' => $line,
                        'company' => '',
                        'dates' => '',
                        'location' => '',
                        'bullets' => [],
                    ];
                }
            }
        }

        return $experiences;
    }

    /**
     * Parse education entries into structured format
     * 
     * @param array $educationLines Raw education lines
     * @return array Structured education entries
     */
    private function parseEducation(array $educationLines): array
    {
        $educations = [];

        foreach ($educationLines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            // Try to extract degree, institution, and dates
            // Pattern: "Degree, Institution, Dates" or "Degree - Institution - Dates"
            if (preg_match('/^(.+?)(?:,\s*|–\s*)(.+?)(?:,\s*|–\s*)(.+)$/', $line, $match)) {
                $educations[] = [
                    'degree' => trim($match[1]),
                    'institution' => trim($match[2]),
                    'dates' => trim($match[3]),
                ];
            } else {
                // Simple format: just the line
                $educations[] = [
                    'degree' => $line,
                    'institution' => '',
                    'dates' => '',
                ];
            }
        }

        return $educations;
    }
}

