<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\Extractors\PdfExtractor;
use App\Services\Extractors\DocxExtractor;
use App\Services\Exporter\CvExporter;
use App\Services\Normalizer\CvNormalizer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class CvImportController extends Controller
{
    public function show()
    {
        return view('cv.upload');
    }

    public function import(
        Request $req,
        PdfExtractor $pdf,
        DocxExtractor $docx,
        CvNormalizer $normalizer,
        CvExporter $exporter
    ) {
        $validated = $req->validate([
            'files' => 'required|array|min:1',
            'files.*' => 'required|file|mimes:pdf,docx|max:8192',
        ]);

        $files = $req->file('files', []);
        if (count($files) === 0) {
            throw ValidationException::withMessages([
                'files' => 'Please choose at least one PDF or DOCX file.',
            ]);
        }

        $baseOutput = storage_path('app/outputs');
        @mkdir($baseOutput, 0775, true);

        $relative = date('Y/m/d/His') . '_' . Str::random(6);
        $targetDir = $baseOutput . DIRECTORY_SEPARATOR . $relative;
        @mkdir($targetDir, 0775, true);

        $processed = [];
        $skipped = [];

        foreach ($files as $file) {
            if (!$file->isValid()) {
                $skipped[] = $file->getClientOriginalName() . ' (upload failed)';
                continue;
            }

            $originalName = $file->getClientOriginalName();
            $extension = strtolower($file->getClientOriginalExtension() ?: '');
            $mime = $file->getMimeType() ?? '';

            $stored = $file->store('incoming');
            $fullPath = Storage::path($stored);

            try {
                if ($extension === 'pdf' || Str::contains($mime, 'pdf')) {
                    $raw = $pdf->extract($fullPath);
                } else {
                    $raw = $docx->extract($fullPath);
                }
            } catch (\Throwable $e) {
                $skipped[] = $originalName . ' (parse error: ' . $e->getMessage() . ')';
                Storage::delete($stored);
                continue;
            }

            if ($stored) {
                Storage::delete($stored);
            }

            if (trim($raw) === '') {
                $skipped[] = $originalName . ' (empty content)';
                continue;
            }

            $structured = $normalizer->toStructured($raw);
            $outPath = $exporter->make($structured, $targetDir, 'docx');

            $processed[] = [
                'source' => $originalName,
                'result' => basename($outPath),
            ];
        }

        $bundle = null;
        if (!empty($processed)) {
            $bundle = 'bundle_' . date('Ymd_His') . '_' . Str::random(6) . '.zip';
            $zipPath = storage_path("app/{$bundle}");
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE) === true) {
                foreach (glob($targetDir . '/*.docx') ?: [] as $doc) {
                    $zip->addFile($doc, basename($doc));
                }
                $zip->close();
            } else {
                $bundle = null;
            }
        }

        return view('cv.result', [
            'processed' => $processed,
            'bundle' => $bundle,
            'target' => str_replace(storage_path('app') . DIRECTORY_SEPARATOR, '', $targetDir),
            'skipped' => $skipped,
        ]);
    }
}
