<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BatchCvController;
use App\Http\Controllers\CvImportController;

Route::get('/', [CvImportController::class, 'show'])->name('cv.form');
Route::post('/import', [CvImportController::class, 'import'])->name('cv.import');

Route::post('/batch/process', [BatchCvController::class, 'process'])->name('cv.process');
Route::get('/batch/download/{bundle}', [BatchCvController::class, 'download'])->name('cv.download');
Route::post('/batch/update', [BatchCvController::class, 'update'])->name('cv.update');
Route::get('/batch/preview', [BatchCvController::class, 'preview'])->name('cv.preview');

// CV Generator routes (new pipeline)
Route::get('/cv/generate/{profileKey}', [\App\Http\Controllers\CvGeneratorController::class, 'generate'])->name('cv.generate');
Route::get('/cv/profiles', [\App\Http\Controllers\CvGeneratorController::class, 'listProfiles'])->name('cv.profiles');
