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
use PhpOffice\PhpWord\IOFactory;
use Symfony\Component\HttpFoundation\Response;
use App\Models\ProcessedDocument;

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

        $relativeInput = $this->sanitizeRelativePath($data['output_rel']);
        $relativeTarget = $this->buildRelativeTarget($relativeInput);
        $targetDir = storage_path('app' . DIRECTORY_SEPARATOR . $relativeTarget);

        @mkdir($targetDir, 0775, true);

        $processed = [];
        $skipped = [];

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
            $cleanData = $this->normalizeStructuredData($structured);
            $outFile = $export->make($cleanData, $targetDir, $data['format']);
            $fileName = basename($outFile);

            if ($data['format'] === 'docx') {
                $metaPath = $relativeTarget . '/' . pathinfo($fileName, PATHINFO_FILENAME) . '.json';
                Storage::disk('local')->put(
                    $metaPath,
                    json_encode($cleanData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
                );
            }

            $document = ProcessedDocument::updateOrCreate(
                [
                    'target'    => $relativeTarget,
                    'file_name' => $fileName,
                ],
                [
                    'source_name' => $origName,
                    'format'      => $data['format'],
                    'data'        => $cleanData,
                ]
            );
            $document->refresh();

            $processed[] = [
                'id'     => $document->id,
                'source' => $origName,
                'result' => $fileName,
                'data'   => $cleanData,
                'target' => $relativeTarget,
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

        $documents = ProcessedDocument::where('target', $relativeTarget)->get()->keyBy('file_name');
        foreach ($processed as &$row) {
            $match = $documents[$row['result']] ?? null;
            if ($match) {
                $row['id'] = $match->id;
                $row['data'] = $match->data ?? $row['data'];
            }
        }
        unset($row);

        return view('cv.result', [
            'processed' => $processed,
            'bundle'    => $bundle,
            'target'    => $relativeTarget,
            'skipped'   => $skipped,
        ]);

    }

    public function download(string $bundle)
    {
        $path = storage_path("app/{$bundle}");
        abort_unless(is_file($path), 404);
        return response()->download($path)->deleteFileAfterSend(true);
    }

    public function update(Request $request, CvExporter $exporter): Response
    {
        $payload = $request->validate([
            'id'            => 'nullable|integer|exists:processed_documents,id',
            'target'        => 'required_without:id|string',
            'file'          => 'required_without:id|string',
            'bundle'        => 'nullable|string',
            'data'          => 'required|array',
            'data.full_name'=> 'nullable|string|max:255',
            'data.headline' => 'nullable|string',
            'data.address'  => 'nullable|string',
            'data.phone'    => 'nullable|string|max:255',
            'data.email'    => 'nullable|string|max:255',
            'data.linkedin' => 'nullable|string|max:255',
            'data.website'  => 'nullable|string|max:255',
            'data.nationality' => 'nullable|string|max:255',
            'data.visa'     => 'nullable|string|max:255',
            'data.summary'  => 'nullable|string',
            'data.experience' => 'nullable|array',
            'data.experience.*' => 'nullable|string',
            'data.education' => 'nullable|array',
            'data.education.*' => 'nullable|string',
            'data.certificates' => 'nullable|array',
            'data.certificates.*' => 'nullable|string',
            'data.courses'   => 'nullable|array',
            'data.courses.*' => 'nullable|string',
            'data.skills'    => 'nullable|array',
            'data.skills.*'  => 'nullable|string',
            'data.languages' => 'nullable|array',
            'data.languages.*' => 'nullable|string',
        ]);

        if (!empty($payload['id'])) {
            $document = ProcessedDocument::findOrFail($payload['id']);
        } else {
            $relative = $this->buildRelativeTarget($this->sanitizeRelativePath($payload['target']));
            $fileName = basename($payload['file']);
            $document = ProcessedDocument::firstOrCreate(
                ['target' => $relative, 'file_name' => $fileName],
                ['format' => 'docx', 'source_name' => $payload['file'] ?? $fileName]
            );
        }

        $relative = $document->target;
        $directory = storage_path('app' . DIRECTORY_SEPARATOR . $relative);
        abort_unless(is_dir($directory), 404, 'Target directory not found.');

        $fileName = $document->file_name;
        $docPath = $directory . DIRECTORY_SEPARATOR . $fileName;
        abort_unless(is_file($docPath), 404, 'Generated document not found.');

        $data = $this->normalizeStructuredData($payload['data']);
        $data['certificates'] = $data['certificates'] ?? $data['courses'] ?? [];

        $exporter->make($data, $directory, 'docx', $fileName);

        $metaPath = $relative . '/' . pathinfo($fileName, PATHINFO_FILENAME) . '.json';
        Storage::disk('local')->put(
            $metaPath,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
        );

        $document->data = $data;
        $document->save();

        if (!empty($payload['bundle'])) {
            $this->rebuildBundle($relative, $payload['bundle']);
        }

        return response()->json([
            'status' => 'ok',
            'result' => $fileName,
            'data'   => $document->data,
        ]);
    }

    public function preview(Request $request): Response
    {
        $payload = $request->validate([
            'id'     => 'nullable|integer|exists:processed_documents,id',
            'target' => 'nullable|string',
            'file'   => 'nullable|string',
        ]);

        if (!empty($payload['id'])) {
            $document = ProcessedDocument::find($payload['id']);
            abort_unless($document, 404, 'Document not found.');
            $relative = $document->target;
            $fileName = $document->file_name;
        } else {
            $relative = $this->buildRelativeTarget($this->sanitizeRelativePath((string) ($payload['target'] ?? '')));
            $fileName = basename((string) ($payload['file'] ?? ''));
        }

        $directory = storage_path('app' . DIRECTORY_SEPARATOR . $relative);
        abort_unless(is_dir($directory), 404, 'Target directory not found.');

        $docPath = $directory . DIRECTORY_SEPARATOR . $fileName;
        abort_unless(is_file($docPath), 404, 'Generated document not found.');

        try {
            $phpWord = IOFactory::load($docPath, 'Word2007');
            $writer = IOFactory::createWriter($phpWord, 'HTML');
            ob_start();
            $writer->save('php://output');
            $html = ob_get_clean();
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unable to render preview.',
            ], 500);
        }

        return response()->json([
            'status' => 'ok',
            'html'   => $html,
        ]);
    }

    private function sanitizeRelativePath(string $path): string
    {
        $path = str_replace("\0", '', $path);
        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#/{2,}#', '/', $path);

        $segments = explode('/', $path);
        $clean = [];
        foreach ($segments as $segment) {
            $segment = trim($segment);
            if ($segment === '' || $segment === '.' || $segment === '..') {
                continue;
            }
            $segment = preg_replace('/[:*?"<>|]/', '', $segment);
            if ($segment !== '') {
                $clean[] = $segment;
            }
        }

        return implode('/', $clean);
    }

    private function buildRelativeTarget(string $path): string
    {
        $path = trim($path, '/');
        if ($path === '') {
            return 'outputs';
        }

        if ($path === 'outputs' || str_starts_with($path, 'outputs/')) {
            return $path;
        }

        return 'outputs/' . $path;
    }

    private function normalizeStructuredData(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $clean[$key] = $this->normalizeStructuredData($value);
            } elseif (is_string($value)) {
                $clean[$key] = $this->sanitizeUtf8String($value);
            } else {
                $clean[$key] = $value;
            }
        }
        return $clean;
    }

    private function sanitizeUtf8String(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $encoding = mb_detect_encoding($value, ['UTF-8', 'Windows-1252', 'ISO-8859-1', 'ASCII'], true);
        if ($encoding && $encoding !== 'UTF-8') {
            $value = mb_convert_encoding($value, 'UTF-8', $encoding);
        } elseif (!$encoding) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        $value = preg_replace('/\x1A/u', '', $value);
        return $value;
    }

    private function rebuildBundle(string $relativeTarget, string $bundle): void
    {
        if ($bundle === '') {
            return;
        }

        if (!preg_match('/^bundle_[A-Za-z0-9_-]+\.zip$/', $bundle)) {
            return;
        }

        $zipPath = storage_path("app/{$bundle}");
        @unlink($zipPath);

        $directory = storage_path('app' . DIRECTORY_SEPARATOR . $relativeTarget);
        if (!is_dir($directory)) {
            return;
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
            return;
        }

        $files = glob($directory . '/*.{docx,pdf}', GLOB_BRACE) ?: [];
        foreach ($files as $file) {
            $zip->addFile($file, basename($file));
        }
        $zip->close();
    }
}
