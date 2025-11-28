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
use App\Models\ProcessedDocument;

class CvImportController extends Controller
{
    public function show()
    {
        // Get files count per day for the last 30 days
        $days = 30;
        $startDate = now()->subDays($days)->startOfDay();
        
        // Get all documents in the date range
        $documents = ProcessedDocument::where('created_at', '>=', $startDate)
            ->get()
            ->groupBy(function ($item) {
                return $item->created_at->format('Y-m-d');
            })
            ->map(function ($group) {
                return $group->count();
            });

        // Fill in missing days with 0
        $chartLabels = [];
        $chartCounts = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->format('Y-m-d');
            $chartLabels[] = now()->subDays($i)->format('M d');
            $chartCounts[] = $documents->get($date, 0);
        }

        // Get files per month analytics (last 12 months)
        $months = 12;
        $monthStartDate = now()->subMonths($months)->startOfMonth();
        
        $monthlyDocuments = ProcessedDocument::where('created_at', '>=', $monthStartDate)
            ->get()
            ->groupBy(function ($item) {
                return $item->created_at->format('Y-m');
            })
            ->map(function ($group) {
                return $group->count();
            });

        // Fill in missing months with 0
        $monthLabels = [];
        $monthCounts = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $monthKey = now()->subMonths($i)->format('Y-m');
            $monthLabels[] = now()->subMonths($i)->format('M Y');
            $monthCounts[] = $monthlyDocuments->get($monthKey, 0);
        }

        return view('cv.upload', [
            'chartLabels' => $chartLabels,
            'chartCounts' => $chartCounts,
            'monthLabels' => $monthLabels,
            'monthCounts' => $monthCounts,
        ]);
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
        $relativeTarget = 'outputs/' . $relative;
        $targetDir = storage_path('app' . DIRECTORY_SEPARATOR . $relativeTarget);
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
                $reason = $pdf->getLastError();
                $skipped[] = $originalName . ' (' . ($reason !== '' ? $reason : 'empty content') . ')';
                continue;
            }

            $structured = $normalizer->toStructured($raw);
            $cleanData = $this->normalizeStructuredData($structured);
            $outPath = $exporter->make($cleanData, $targetDir, 'docx');
            $fileName = basename($outPath);

            $metaPath = $relativeTarget . '/' . pathinfo($fileName, PATHINFO_FILENAME) . '.json';
            Storage::disk('local')->put(
                $metaPath,
                json_encode($cleanData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
            );

            $document = ProcessedDocument::updateOrCreate(
                [
                    'target'    => $relativeTarget,
                    'file_name' => $fileName,
                ],
                [
                    'source_name' => $originalName,
                    'format'      => 'docx',
                    'data'        => $cleanData,
                ]
            );
            $document->refresh();

            $processed[] = [
                'id'     => $document->id,
                'source' => $originalName,
                'result' => $fileName,
                'data'   => $document->data ?? $cleanData,
                'target' => $relativeTarget,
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
            'bundle' => $bundle,
            'target' => $relativeTarget,
            'skipped' => $skipped,
        ]);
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
}
