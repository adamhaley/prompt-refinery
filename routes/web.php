<?php

use App\Http\Controllers\ArtifactController;
use App\Http\Controllers\PromptReferenceImageController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/admin'));
Route::get('/dashboard', fn () => redirect('/admin'))->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/artifacts/{artifact}', [ArtifactController::class, 'show'])->name('artifacts.show');
    Route::get('/artifacts/{artifact}/download', [ArtifactController::class, 'download'])->name('artifacts.download');
    Route::get('/reference-images/{referenceImage}', [PromptReferenceImageController::class, 'show'])->name('reference-images.show');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
