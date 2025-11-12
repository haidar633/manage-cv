<?php
namespace App\Services\Normalizer;

class CvNormalizer {
    public function toStructured(string $raw): array
    {
        $text = trim($raw);

        preg_match('/([A-Z][a-z]+(?:\s[A-Z][a-z]+){1,3})/', $text, $mName);
        preg_match('/\b\S+@\S+\.\S+\b/', $text, $mEmail);
        preg_match('/\+?\d[\d\s\-\(\)]{7,}/', $text, $mPhone);

        $summary    = $this->grabBetween($text, ['Summary','Profile'], ['Experience','Professional Experience','Work Experience','Education']);
        $expBlock   = $this->grabBetween($text, ['Experience','Professional Experience','Work Experience'], ['Education','Skills','Languages']);
        $educationB = $this->grabBetween($text, ['Education','Academic Background'], ['Skills','Languages','Certificates','Projects']);
        $skillsB    = $this->grabBetween($text, ['Skills','Technical Skills'], ['Languages','Certificates','Projects','References']);
        $langB      = $this->grabBetween($text, ['Languages'], ['Skills','Certificates','Projects','References']);

        return [
            'full_name' => $mName[1] ?? '',
            'address'   => '',
            'phone'     => $mPhone[0] ?? '',
            'email'     => $mEmail[0] ?? '',
            'summary'   => trim($summary),
            'experience'=> $this->splitLines($expBlock),
            'education' => $this->splitLines($educationB),
            'skills'    => $this->splitInline($skillsB),
            'languages' => $this->splitInline($langB),
        ];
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
