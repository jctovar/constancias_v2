<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\CertificatePdf;
use Illuminate\Http\Response;

class CertificatePdfController extends Controller
{
    public function show(string $folio, CertificatePdf $pdf): Response
    {
        $certificate = Certificate::where('folio', $folio)->first();

        if (! $certificate) {
            abort(404);
        }

        $bytes = $pdf->render($certificate);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$certificate->folio.'.pdf"',
        ]);
    }
}
