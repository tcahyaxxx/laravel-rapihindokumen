<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DocumentController;

Route::get('/', [DocumentController::class, 'index'])
    ->name('documents.index');

Route::post('/upload', [DocumentController::class, 'upload'])
    ->name('documents.upload');

Route::get('/download/{document}', [DocumentController::class, 'download'])
    ->name('documents.download');

Route::get('/result/{document}', [DocumentController::class, 'result'])
    ->name('documents.result');
