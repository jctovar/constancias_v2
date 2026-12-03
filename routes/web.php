<?php

use App\Http\Controllers\CertificatePdfController;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect(Filament::getUrl());
});

Route::get('/certificate/pdf/{folio}', [CertificatePdfController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('certificate.pdf');
