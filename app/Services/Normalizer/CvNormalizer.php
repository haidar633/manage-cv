<?php
namespace App\Services\Normalizer;

use App\Services\ParaphraseService;

class CvNormalizer {
    private ParaphraseService $paraphraseService;

    public function __construct(ParaphraseService $paraphraseService)
    {
        $this->paraphraseService = $paraphraseService;
    }

    public function toStructured(string $raw): array
    {
        $text = trim($raw);

        preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $mEmail);
        preg_match('/\+?\d[\d\s\-\(\)]{7,}/', $text, $mPhone);

        $lines = $this->splitLines($text);

        // Improved full name extraction - get the first line that looks like a name
        $fullName = $this->extractFullName($text, $lines);
        
        $email = $mEmail[0] ?? $this->findPatternInLines($lines, '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i');
        $phone = $mPhone[0] ?? $this->findPatternInLines($lines, '/\+?\d[\d\s\-\(\)]{7,}/');
        $linkedin = $this->findPatternInLines($lines, '/https?:\/\/([\w]+\.)?linkedin\.com\/[^\s]+/i')
            ?? $this->extractByLabel($lines, ['linkedin']);
        $nationality = $this->extractByLabel($lines, ['nationality', 'citizenship']);
        $visa = $this->extractByLabel($lines, ['visa', 'work permit', 'permit']);
        $address = $this->extractByLabel($lines, ['address', 'location', 'residence', 'based in']);

        // Extract job title/headline from the whole document (don't paraphrase - keep original)
        $headline = $this->extractJobTitle($text, $lines);

        // Extract sections
        $summary    = $this->grabBetween($text, ['Summary','Profile'], ['Experience','Professional Experience','Work Experience','Education']);
        $expBlock   = $this->grabBetween($text, ['Experience','Professional Experience','Work Experience'], ['Education','Skills','Languages','Certificates']);
        $educationB = $this->grabBetween($text, ['Education','Academic Background'], ['Skills','Languages','Certificates','Projects']);
        $skillsB    = $this->grabBetween($text, ['Skills','Technical Skills', 'Skills & Expertise'], ['Languages','Certificates','Projects','References','Education']);
        $certB      = $this->grabBetween($text, ['Certificates','Certificates & Courses', 'Courses'], ['Skills','Languages','Projects','References']);
        
        // Extract languages - try multiple approaches
        $langB = $this->grabBetween($text, ['Languages', 'Language'], ['Skills','Certificates','Projects','References','Education','Summary']);
        // If not found, try to find languages at the end of the document
        if (trim($langB) === '') {
            $langB = $this->extractLanguagesFromEnd($text);
        }

        // Process experience, education, skills, languages, certificates
        $experience = $this->splitLines($expBlock);
        $education = $this->splitLines($educationB);
        $skills = $this->splitInline($skillsB);
        $languages = $this->formatLanguages($langB);
        $certificates = $this->splitLines($certB);

        // Handle summary: paraphrase if found, otherwise generate from Skills & Experience
        $summary = trim($summary);
        if ($summary !== '') {
            // Paraphrase the existing summary
            $summary = $this->paraphraseService->paraphrase($summary);
        } else {
            // Generate summary from Skills & Expertise & Experience
            $summary = $this->paraphraseService->generateSummary($skills, $experience);
        }

        return [
            'full_name' => $fullName,
            'headline'  => $headline,
            'address'   => $address,
            'phone'     => $phone ? $this->cleanContactValue($phone) : '',
            'email'     => $email ? strtolower($email) : '',
            'linkedin'  => $linkedin ?? '',
            'website'   => '',
            'nationality' => $nationality ?? '',
            'visa'        => $visa ?? '',
            'summary'   => $summary,
            'experience'=> $experience,
            'education' => $education,
            'skills'    => $skills,
            'languages' => $languages,
            'certificates' => $certificates,
        ];
    }

    /**
     * Extract job title from the whole document
     */
    private function extractJobTitle(string $text, array $lines): string
    {
        // Look for common job title patterns in the document
        // 1. Check after name (common pattern: Name\nJob Title)
        if (count($lines) >= 2) {
            $secondLine = trim($lines[1] ?? '');
            // If second line looks like a job title (not email, phone, etc.)
            if ($secondLine !== '' && 
                !preg_match('/@|phone|\+?\d{7,}/i', $secondLine) &&
                strlen($secondLine) < 100 &&
                !preg_match('/^(Address|Email|Phone|LinkedIn|Nationality|Visa|Summary|Experience|Education|Skills|Languages)/i', $secondLine)) {
                return $secondLine;
            }
        }

        // 2. Look for job titles in experience section
        $expBlock = $this->grabBetween($text, ['Experience','Professional Experience','Work Experience'], ['Education','Skills','Languages']);
        if ($expBlock !== '') {
            $expLines = $this->splitLines($expBlock);
            foreach ($expLines as $line) {
                // Look for lines that might be job titles (short, capitalized, before dates)
                if (preg_match('/^([A-Z][a-z]+(?:\s+[A-Z][a-z]+){0,4})\s+(?:at|@|\d{4}|\w+\s+\d{4})/i', $line, $match)) {
                    return trim($match[1]);
                }
                // Look for standalone job titles (short capitalized phrases)
                if (preg_match('/^([A-Z][a-z]+(?:\s+[A-Z][a-z]+){0,4})$/u', trim($line), $match) && 
                    strlen($match[1]) < 60 && 
                    strlen($match[1]) > 5) {
                    return trim($match[1]);
                }
            }
        }

        // 3. Look for job title keywords in the document
        $jobTitleKeywords = [
            'Software Engineer', 'Developer', 'Manager', 'Director', 'Analyst', 'Consultant',
            'Specialist', 'Coordinator', 'Administrator', 'Designer', 'Architect', 'Lead',
            'Senior', 'Junior', 'Principal', 'Executive', 'Officer', 'Associate'
        ];
        
        foreach ($jobTitleKeywords as $keyword) {
            if (stripos($text, $keyword) !== false) {
                // Try to extract the full job title around this keyword
                $pos = stripos($text, $keyword);
                $start = max(0, $pos - 30);
                $end = min(strlen($text), $pos + strlen($keyword) + 30);
                $context = substr($text, $start, $end - $start);
                
                // Extract potential job title from context
                if (preg_match('/([A-Z][a-z]+(?:\s+[A-Z][a-z]+){0,5}\s+' . preg_quote($keyword, '/') . ')/i', $context, $match)) {
                    return trim($match[1]);
                } elseif (preg_match('/(' . preg_quote($keyword, '/') . '(?:\s+[A-Z][a-z]+){0,3})/i', $context, $match)) {
                    return trim($match[1]);
                }
            }
        }

        return '';
    }

    /**
     * Extract languages from the end of the document if not found in a section
     */
    private function extractLanguagesFromEnd(string $text): string
    {
        // Look for common language patterns near the end of the document
        $lines = $this->splitLines($text);
        $langKeywords = ['english', 'arabic', 'french', 'spanish', 'german', 'italian', 'portuguese', 'chinese', 'japanese', 'korean', 'russian', 'hindi', 'fluent', 'native', 'proficient', 'basic', 'intermediate', 'advanced'];
        
        // Check last 10 lines for language mentions
        $lastLines = array_slice($lines, -10);
        $found = [];
        
        foreach ($lastLines as $line) {
            $lineLower = strtolower($line);
            foreach ($langKeywords as $keyword) {
                if (stripos($lineLower, $keyword) !== false) {
                    // Check if this line contains language info
                    if (preg_match('/\b(english|arabic|french|spanish|german|italian|portuguese|chinese|japanese|korean|russian|hindi)\b/i', $line, $match)) {
                        $found[] = $line;
                        break;
                    }
                }
            }
        }
        
        return implode("\n", $found);
    }

    /**
     * Format languages section - extract and format as array
     */
    private function formatLanguages(string $block): array
    {
        if (trim($block) === '') {
            return [];
        }

        // Split by common delimiters (more flexible)
        $languages = preg_split('/[,•;|\n\r]+/', trim($block));
        $languages = array_filter(array_map('trim', $languages));
        
        if (empty($languages)) {
            return [];
        }
        
        // Clean up each language entry
        $formatted = [];
        foreach ($languages as $lang) {
            $lang = trim($lang);
            if ($lang === '' || strlen($lang) < 2) continue;
            
            // Skip if it looks like a section header or other text
            if (preg_match('/^(Skills|Experience|Education|Certificates|Summary|References)/i', $lang)) {
                continue;
            }
            
            // Remove "Languages:" or "Language:" prefix if present
            $lang = preg_replace('/^Languages?:\s*/i', '', $lang);
            
            // Format: "English (Fluent)" or "English | Fluent" -> keep as is for now, exporter will format
            if (preg_match('/^([^|(\-–:]+?)(?:\s*[|:]\s*|\(|–|-)([^)]+)\)?$/i', $lang, $match)) {
                $langName = trim($match[1]);
                $proficiency = trim($match[2]);
                if ($proficiency !== '' && strlen($proficiency) < 30) {
                    $formatted[] = $langName . ' (' . $proficiency . ')';
                } else {
                    $formatted[] = $langName;
                }
            } 
            // If already in "Language: value" format, keep it
            elseif (preg_match('/^([^:]+):\s*(.+)$/', $lang, $match)) {
                $formatted[] = trim($match[1]) . ': ' . trim($match[2]);
            }
            else {
                // Just add the language as is if it's reasonable length
                if (strlen($lang) < 50) {
                    $formatted[] = $lang;
                }
            }
        }

        return array_values(array_filter($formatted));
    }

    /**
     * Extract full name from text - improved method
     */
    private function extractFullName(string $text, array $lines): string
    {
        // Try to find name pattern at the beginning of the document
        // Look for capitalized words (2-4 words) that appear early in the document
        if (preg_match('/^([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,3})\s*$/m', $text, $match)) {
            $potentialName = trim($match[1]);
            // Make sure it's not an email, phone, or section header
            if (!preg_match('/@|\+?\d{7,}|^(Summary|Experience|Education|Skills|Languages|Certificates|Address|Phone|Email)/i', $potentialName)) {
                return $potentialName;
            }
        }

        // Try first few lines
        foreach (array_slice($lines, 0, 5) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            
            // Skip if it looks like contact info or section header
            if (preg_match('/@|\+?\d{7,}|^(Summary|Experience|Education|Skills|Languages|Certificates|Address|Phone|Email|LinkedIn)/i', $line)) {
                continue;
            }
            
            // Check if it looks like a name (2-4 capitalized words)
            if (preg_match('/^([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,3})$/u', $line, $match)) {
                return $match[1];
            }
            
            // Also try if it starts with capitalized words (might have extra text)
            if (preg_match('/^([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,3})/u', $line, $match)) {
                // Check if the rest of the line is short (likely a name)
                $rest = trim(substr($line, strlen($match[1])));
                if (strlen($rest) < 50) {
                    return $match[1];
                }
            }
        }

        // Fallback: return first non-empty line that doesn't look like contact info
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && !preg_match('/@|\+?\d{7,}|^(Summary|Experience|Education|Skills|Languages|Certificates)/i', $line)) {
                return $line;
            }
        }
        
        return '';
    }

    private function firstNonEmptyLine(array $lines): string
    {
        foreach ($lines as $line) {
            if ($line !== '') {
                return $line;
            }
        }
        return '';
    }

    private function findPatternInLines(array $lines, string $pattern): ?string
    {
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            if (preg_match($pattern, $line, $match)) {
                return trim($match[0]);
            }
        }
        return null;
    }

    private function extractByLabel(array $lines, array $labels): ?string
    {
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            foreach ($labels as $label) {
                $position = stripos($line, $label);
                if ($position !== false) {
                    $after = trim(substr($line, $position + strlen($label)));
                    $after = ltrim($after, " :.-");
                    if ($after !== '') {
                        return $after;
                    }
                }
            }
        }
        return null;
    }

    private function cleanContactValue(string $value): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value));
        return rtrim($value, '.;,');
    }

    private function grabBetween(string $text, array $fromAny, array $toAny): string
    {
        $start = null; $startLabelLen = 0;
        foreach ($fromAny as $f) {
            $pos = stripos($text, $f);
            if ($pos !== false && ($start === null || $pos < $start)) {
                $start = $pos + strlen($f); $startLabelLen = strlen($f);
            }
        }
        if ($start === null) return '';
        $end = strlen($text);
        foreach ($toAny as $t) {
            $pos = stripos($text, $t, $start);
            if ($pos !== false) $end = min($end, $pos);
        }
        return substr($text, $start, $end - $start);
    }

    private function splitLines(string $block): array {
        $a = preg_split('/\R+/', trim($block)) ?: [];
        return array_values(array_filter(array_map('trim', $a)));
    }
    private function splitInline(string $block): array {
        $a = preg_split('/[,•;|\n]+/', trim($block)) ?: [];
        return array_values(array_filter(array_map('trim', $a)));
    }
}
