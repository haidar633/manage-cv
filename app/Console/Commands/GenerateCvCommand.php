<?php

namespace App\Console\Commands;

use App\Services\CvGenerator;
use Illuminate\Console\Command;

/**
 * Artisan command to generate CV for a profile
 * 
 * Usage: php artisan cv:generate {profileKey}
 */
class GenerateCvCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cv:generate {profile : The profile key from config/cv.php} 
                            {--no-pdf : Skip PDF export, only generate DOCX}
                            {--list : List available profiles}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate CV for a specific profile';

    /**
     * Execute the console command.
     */
    public function handle(CvGenerator $cvGenerator): int
    {
        if ($this->option('list')) {
            return $this->listProfiles();
        }

        $profileKey = $this->argument('profile');
        $exportPdf = !$this->option('no-pdf');

        $this->info("Generating CV for profile: {$profileKey}");

        try {
            $result = $cvGenerator->generateForProfile($profileKey, $exportPdf);

            $this->info('✓ CV generated successfully!');
            $this->line('');
            $this->line('Generated files:');
            $this->line('  DOCX: ' . $result['docx']);
            
            if (isset($result['pdf'])) {
                $this->line('  PDF:  ' . $result['pdf']);
            }

            return Command::SUCCESS;
        } catch (\RuntimeException $e) {
            $this->error('Error: ' . $e->getMessage());
            return Command::FAILURE;
        } catch (\Throwable $e) {
            $this->error('Unexpected error: ' . $e->getMessage());
            $this->error($e->getTraceAsString());
            return Command::FAILURE;
        }
    }

    /**
     * List available profiles
     */
    private function listProfiles(): int
    {
        $profiles = config('cv.profiles', []);

        if (empty($profiles)) {
            $this->warn('No profiles configured in config/cv.php');
            return Command::SUCCESS;
        }

        $this->info('Available profiles:');
        $this->line('');

        foreach ($profiles as $key => $profile) {
            $this->line("  • {$key}");
            $this->line("    Source: {$profile['source']}");
            $this->line("    Output: {$profile['output_dir']}");
            $this->line('');
        }

        return Command::SUCCESS;
    }
}

