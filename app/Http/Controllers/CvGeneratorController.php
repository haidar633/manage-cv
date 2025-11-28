<?php

namespace App\Http\Controllers;

use App\Services\CvGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * CV Generator Controller
 * 
 * Handles HTTP requests for CV generation.
 */
class CvGeneratorController extends Controller
{
    public function __construct(
        private CvGenerator $cvGenerator
    ) {}

    /**
     * Generate CV for a profile
     * 
     * @param Request $request
     * @param string $profileKey Profile key from config
     * @return JsonResponse|BinaryFileResponse
     */
    public function generate(Request $request, string $profileKey)
    {
        try {
            $exportPdf = $request->boolean('pdf', true);
            $download = $request->boolean('download', false);

            $result = $this->cvGenerator->generateForProfile($profileKey, $exportPdf);

            if ($download) {
                // Return file download
                $filePath = $result['pdf'] ?? $result['docx'];
                if (file_exists($filePath)) {
                    return response()->download($filePath);
                }
            }

            // Return JSON response with file paths
            return response()->json([
                'success' => true,
                'profile' => $profileKey,
                'files' => $result,
                'message' => 'CV generated successfully',
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => 'An error occurred while generating the CV',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * List available profiles
     * 
     * @return JsonResponse
     */
    public function listProfiles(): JsonResponse
    {
        $profiles = config('cv.profiles', []);
        
        return response()->json([
            'profiles' => array_keys($profiles),
        ]);
    }
}

