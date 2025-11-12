<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use ZipArchive;
use Illuminate\Support\Str;
use App\Services\Extractors\PdfExtractor;
use App\Services\Extractors\DocxExtractor;
use App\Services\Normalizer\CvNormalizer;
use App\Services\Exporter\CvExporter;

class BatchCvController extends Controller
{
    public function process(
        Request $req,
        PdfExtractor $pdf,
        DocxExtractor $docx,
        CvNormalizer $norm,
        CvExporter $export
    ) {
        $data = $req->validate([
            // Browser sends *files* from all selected folders thanks to webkitdirectory
            'files.*'      => 'required|file',
            'format'       => 'required|in:docx,pdf',
            'output_rel'   => 'required|string', // e.g. client_A/nov-2025
        ]);

        // You define a base output root on server:
        $baseOut = storage_path('app/outputs');
        @mkdir($baseOut, 0775, true);

        // Sanitize relative path
        $rel = trim($data['output_rel'], "/\\");
        $rel = preg_replace('/\.+/', '.', $rel); // collapse ..
        $targetDir = $baseOut . DIRECTORY_SEPARATOR . $rel;

        @mkdir($targetDir, 0775, true);

        $processed = [];
        foreach ($req->file('files', []) as $file) {
            if (!$file->isValid()) continue;

            $origName = $file->getClientOriginalName();
            $lower    = strtolower($origName);
            $mime     = $file->getMimeType() ?? '';

            // STRICT allowlist: only pdf/docx
            $isPdf  = str_ends_with($lower, '.pdf') ||
                str_contains($mime, 'pdf');
            $isDocx = str_ends_with($lower, '.docx') ||
                str_contains($mime, 'officedocument.wordprocessingml.document');

            if (!$isPdf && !$isDocx) {
                // keep a note to show in results if you want
                $skipped[] = $origName ?? 'unknown';
                continue;
            }

            $tmpPath = $file->store('incoming');

            // Extract
            if ($isPdf) {
                $raw = $pdf->extract(storage_path("app/{$tmpPath}"));
            } else { // DOCX
                $raw = $docx->extract(storage_path("app/{$tmpPath}"));
            }

            // Normalize → Export
            $structured = $norm->toStructured($raw);
            $outFile = $export->make($structured, $targetDir, $data['format']);

            $processed[] = [
                'source' => $origName,
                'result' => basename($outFile),
            ];
        }

        // Zip bundle for download
        $bundle = 'bundle_'.date('Ymd_His').'_'.Str::random(6).'.zip';
        $zipPath = storage_path("app/{$bundle}");
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE) === true) {
            $files = glob($targetDir.'/*.{docx,pdf}', GLOB_BRACE) ?: [];
            foreach ($files as $f) $zip->addFile($f, basename($f));
            $zip->close();
        }

        return view('cv.result', [
            'processed' => $processed,
            'bundle'    => $bundle,
            'target'    => str_replace(storage_path('app').DIRECTORY_SEPARATOR, '', $targetDir),
            'skipped'   => $skipped ?? [],
        ]);

    }

    public function download(string $bundle)
    {
        $path = storage_path("app/{$bundle}");
        abort_unless(is_file($path), 404);
        return response()->download($path)->deleteFileAfterSend(true);
    }
}
