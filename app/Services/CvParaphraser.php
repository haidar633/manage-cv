<?php

namespace App\Services;

/**
 * CV Paraphraser Service
 * 
 * Handles AI-powered paraphrasing of CV sections to match professional template style.
 * Uses the existing ParaphraseService for actual paraphrasing.
 */
class CvParaphraser
{
    private const PROMPT_SUMMARY = 'Rewrite this CV summary in professional English. Keep all facts, numbers, and achievements accurate. Make it concise (2-4 sentences) and impactful.';
    
    private const PROMPT_EXPERIENCE = 'Rewrite this CV experience bullet point in professional English. Keep all facts, numbers, dates, and technical terms accurate. Use action verbs and quantify achievements where possible. Return only the bullet point text, no formatting.';
    
    private const PROMPT_EDUCATION = 'Rewrite this CV education entry in professional English. Keep all facts, degrees, institutions, and dates accurate. Make it concise and professional.';
    
    private const PROMPT_SKILLS = 'Rewrite this CV skills list in professional English. Keep all technical terms and skill names accurate. Return a clean, comma-separated list.';

    public function __construct(
        private ParaphraseService $paraphraseService
    ) {}

    /**
     * Paraphrase a CV summary
     * 
     * @param string $rawSummary Raw summary text
     * @return string Paraphrased summary
     */
    public function paraphraseSummary(string $rawSummary): string
    {
        if (trim($rawSummary) === '') {
            return '';
        }

        if (!config('cv.paraphrasing.enabled', true)) {
            return $rawSummary;
        }

        return $this->paraphraseService->paraphrase($rawSummary);
    }

    /**
     * Paraphrase experience entries
     * 
     * @param array $rawExperienceBlocks Array of experience entries
     * @return array Paraphrased experience entries
     */
    public function paraphraseExperience(array $rawExperienceBlocks): array
    {
        if (empty($rawExperienceBlocks)) {
            return [];
        }

        if (!config('cv.paraphrasing.enabled', true)) {
            return $rawExperienceBlocks;
        }

        $paraphrased = [];

        foreach ($rawExperienceBlocks as $experience) {
            $paraphrasedExp = $experience;

            // Paraphrase title if present
            if (!empty($experience['title'])) {
                $paraphrasedExp['title'] = $this->paraphraseService->paraphrase($experience['title']);
            }

            // Paraphrase company name (usually keep as is, but can be cleaned)
            // Company names are typically kept unchanged

            // Paraphrase bullet points
            if (!empty($experience['bullets']) && is_array($experience['bullets'])) {
                $paraphrasedBullets = [];
                foreach ($experience['bullets'] as $bullet) {
                    $paraphrasedBullets[] = $this->paraphraseService->paraphrase(trim($bullet));
                }
                $paraphrasedExp['bullets'] = $paraphrasedBullets;
            }

            $paraphrased[] = $paraphrasedExp;
        }

        return $paraphrased;
    }

    /**
     * Paraphrase education entries
     * 
     * @param array $rawEducationBlocks Array of education entries
     * @return array Paraphrased education entries
     */
    public function paraphraseEducation(array $rawEducationBlocks): array
    {
        if (empty($rawEducationBlocks)) {
            return [];
        }

        if (!config('cv.paraphrasing.enabled', true)) {
            return $rawEducationBlocks;
        }

        $paraphrased = [];

        foreach ($rawEducationBlocks as $education) {
            $paraphrasedEdu = $education;

            // Paraphrase degree description if present
            if (!empty($education['degree'])) {
                $paraphrasedEdu['degree'] = $this->paraphraseService->paraphrase($education['degree']);
            }

            // Institution names are typically kept unchanged
            // Dates are kept unchanged

            $paraphrased[] = $paraphrasedEdu;
        }

        return $paraphrased;
    }

    /**
     * Paraphrase skills text
     * 
     * @param array|string $rawSkills Raw skills (array or string)
     * @return string Paraphrased skills text
     */
    public function paraphraseSkills(array|string $rawSkills): string
    {
        if (empty($rawSkills)) {
            return '';
        }

        if (!config('cv.paraphrasing.enabled', true)) {
            return is_array($rawSkills) ? implode(', ', $rawSkills) : $rawSkills;
        }

        $skillsText = is_array($rawSkills) ? implode(', ', $rawSkills) : $rawSkills;
        
        // For skills, we typically don't paraphrase heavily - just clean up
        return $this->paraphraseService->paraphrase($skillsText);
    }
}

