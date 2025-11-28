<?php

return [
    /*
    |--------------------------------------------------------------------------
    | CV Template Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains the configuration for CV templates and profiles.
    | The base template is the master template that all CVs are generated from.
    | Profiles define source files and output directories for each client.
    |
    */

    /**
     * Base template path - the master template that serves as the backbone
     */
    'base_template' => resource_path('cv/template CV.docx'),

    /**
     * Placeholder naming convention
     * 
     * Placeholders in the template should follow this pattern:
     * PHPWord TemplateProcessor supports ${PLACEHOLDER} format.
     * 
     * Examples:
     * - ${NAME}, ${TITLE}, ${ADDRESS}, ${PHONE}, ${EMAIL}, ${NATIONALITY}, ${VISA}
     * - ${SUMMARY}
     * - ${EXPERIENCE_1_TITLE}, ${EXPERIENCE_1_COMPANY}, ${EXPERIENCE_1_DATES}, ${EXPERIENCE_1_LOCATION}, ${EXPERIENCE_1_BULLETS}
     * - ${EDUCATION_1_DEGREE}, ${EDUCATION_1_INSTITUTION}, ${EDUCATION_1_DATES}
     * - ${SKILLS}
     * - ${LANGUAGES}
     * - ${CERTIFICATES}
     */
    'placeholders' => [
        'name' => '${NAME}',
        'title' => '${TITLE}',
        'address' => '${ADDRESS}',
        'phone' => '${PHONE}',
        'email' => '${EMAIL}',
        'linkedin' => '${LINKEDIN}',
        'website' => '${WEBSITE}',
        'nationality' => '${NATIONALITY}',
        'visa' => '${VISA}',
        'summary' => '${SUMMARY}',
        'experience' => '${EXPERIENCE_%d_TITLE}',
        'education' => '${EDUCATION_%d_DEGREE}',
        'skills' => '${SKILLS}',
        'languages' => '${LANGUAGES}',
        'certificates' => '${CERTIFICATES}',
    ],

    /**
     * AI Paraphrasing Configuration
     */
    'paraphrasing' => [
        'enabled' => true,
        'prompt' => 'Rewrite this CV section in professional English. Keep all facts, numbers, dates, and technical terms accurate. Return bullet points only for lists. Make it concise and impactful.',
        'strength' => 3, // 1-5, higher = more paraphrasing
    ],

    /**
     * Client Profiles
     * 
     * Each profile defines:
     * - source: Path to the raw client CV file
     * - output_dir: Directory where generated PDFs will be saved
     */
    'profiles' => [
        'surayya' => [
            'source' => storage_path('app/templates/surayya_source.docx'),
            'output_dir' => storage_path('app/output/surayya'),
        ],
        // Add more profiles here as needed
    ],

    /**
     * PDF Export Settings
     */
    'pdf' => [
        'enabled' => true,
        'options' => [
            'defaultFont' => 'Times New Roman',
            'isRemoteEnabled' => true,
            'isHtml5ParserEnabled' => true,
        ],
    ],
];

