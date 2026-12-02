<?php

use App\Http\Controllers\CertificatePdfController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::get('/certificate/pdf/{folio}', [CertificatePdfController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('certificate.pdf');
