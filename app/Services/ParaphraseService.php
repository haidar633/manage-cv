<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ParaphraseService
{
    /**
     * Paraphrase the given text using an API or simple rewriting
     */
    public function paraphrase(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }

        // Try using RapidAPI if configured
        $apiKey = config('services.rapidapi.api_key');
        if ($apiKey) {
            return $this->paraphraseWithRapidAPI($text, $apiKey);
        }

        // Fallback to simple text rewriting
        return $this->simpleParaphrase($text);
    }

    /**
     * Generate a summary from given sections
     */
    public function generateSummary(array $skills, array $experience): string
    {
        $combinedText = '';
        
        if (!empty($skills)) {
            $combinedText .= 'Professional with expertise in ' . implode(', ', array_slice($skills, 0, 8)) . '. ';
        }
        
        if (!empty($experience)) {
            $expText = implode('. ', array_slice($experience, 0, 2));
            $combinedText .= 'Experienced professional with a proven track record. ' . $expText . '. ';
        }

        if (trim($combinedText) === '') {
            return '';
        }

        // Try using RapidAPI if configured
        $apiKey = config('services.rapidapi.api_key');
        if ($apiKey) {
            // Paraphrase the combined text to create a professional summary
            $paraphrased = $this->paraphraseWithRapidAPI($combinedText, $apiKey);
            // If the paraphrased text is too long, take the first few sentences
            $sentences = preg_split('/(?<=[.!?])\s+/', trim($paraphrased));
            $sentences = array_filter(array_map('trim', $sentences));
            if (count($sentences) > 4) {
                $paraphrased = implode(' ', array_slice($sentences, 0, 3));
            }
            return $paraphrased;
        }

        // Fallback to simple summary generation
        return $this->simpleSummaryGeneration($combinedText);
    }

    /**
     * Paraphrase using RapidAPI
     */
    private function paraphraseWithRapidAPI(string $text, string $apiKey): string
    {
        try {
            $host = config('services.rapidapi.paraphrase_host');
            
            $response = Http::timeout(30)->withHeaders([
                'x-rapidapi-key' => $apiKey,
                'x-rapidapi-host' => $host,
                'Content-Type' => 'application/json',
            ])->post('https://rewriter-paraphraser-text-changer-multi-language.p.rapidapi.com/rewrite', [
                'language' => 'en',
                'strength' => 3,
                'text' => $text,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                // The API response structure may vary, try common response formats
                $paraphrased = $data['rewrite'] ?? $data['text'] ?? $data['result'] ?? $data['paraphrased'] ?? '';
                
                if (is_array($paraphrased)) {
                    $paraphrased = $paraphrased[0] ?? '';
                }
                
                if (trim($paraphrased) !== '') {
                    return trim($paraphrased);
                }
            } else {
                Log::warning('RapidAPI paraphrasing failed: ' . $response->status() . ' - ' . $response->body());
            }
        } catch (\Throwable $e) {
            Log::warning('RapidAPI paraphrasing error: ' . $e->getMessage());
        }

        // Fallback to simple paraphrasing
        return $this->simpleParaphrase($text);
    }

    /**
     * Simple paraphrasing without API (basic text rewriting)
     */
    private function simpleParaphrase(string $text): string
    {
        // Basic paraphrasing: reorder sentences, use synonyms where possible
        $sentences = preg_split('/(?<=[.!?])\s+/', trim($text));
        $sentences = array_filter(array_map('trim', $sentences));
        
        if (empty($sentences)) {
            return $text;
        }

        // Simple approach: reorder if multiple sentences, otherwise return as is
        if (count($sentences) > 1) {
            // Shuffle sentences for variety (but keep first sentence first if it's likely a title)
            $first = array_shift($sentences);
            shuffle($sentences);
            array_unshift($sentences, $first);
            return implode(' ', $sentences);
        }

        return $text;
    }

    /**
     * Simple summary generation without API
     */
    private function simpleSummaryGeneration(string $text): string
    {
        // Extract key phrases and create a simple summary
        $sentences = preg_split('/(?<=[.!?])\s+/', trim($text));
        $sentences = array_filter(array_map('trim', $sentences));
        
        if (empty($sentences)) {
            return '';
        }

        // Take first 2-3 sentences and combine them
        $summarySentences = array_slice($sentences, 0, 3);
        $summary = implode(' ', $summarySentences);
        
        // Ensure it ends with proper punctuation
        if (!preg_match('/[.!?]$/', $summary)) {
            $summary .= '.';
        }

        return $summary;
    }
}

