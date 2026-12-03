<?php

namespace App\Services;

use App\Models\Certificate;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/**
 * Genera el PDF de una constancia con mPDF: fondo (plantilla), textos,
 * firmantes, QR de verificación y metadatos. La salida es un string binario
 * (S) listo para descargar, adjuntar a correo o devolver en HTTP.
 */
class CertificatePdf
{
    /** Renderiza la constancia y devuelve los bytes del PDF. */
    public function render(Certificate $certificate): string
    {
        // mPDF necesita más memoria que el límite por defecto (128M) al procesar
        // fuentes y plantillas; se eleva en tiempo de ejecución.
        @ini_set('memory_limit', '256M');

        $certificate->loadMissing('event.signers');

        $event = $certificate->event;

        $eventText = trim((string) $event->body_text);
        $certificateText = trim((string) ($certificate->custom_text ?? ''));
        $text = $certificateText !== '' ? $certificateText : $eventText;

        $template = $event->template?->file ?: 'templates/estandar.jpg';

        $color = $event->footer_dark ? '#000000' : '#ffffff';

        $label = match ($event->kind?->value ?? $event->kind) {
            2, '2', 'recognition' => 'Otorga el presente reconocimiento',
            3, '3', 'degree' => 'Registro de Opción de Titulación',
            default => 'Otorga la presente constancia',
        };

        $username = strtoupper($certificate->recipient_name);

        $date = Carbon::parse($event->event_date)->locale('es_MX')->translatedFormat('F Y');

        $signers = $event->signers()->orderBy('name')->get();

        $publicUrl = $this->publicUrl($certificate);

        $templatePath = Storage::disk('public')->path($template);

        if (! is_file($templatePath)) {
            $templatePath = Storage::disk('public')->path('templates/estandar.jpg');
        }

        $html = view('certificate.pdf', [
            'label' => $label,
            'username' => $username,
            'text' => $text,
            'color' => $color,
            'templatePath' => $templatePath,
            'signers' => $signers,
            'date' => $date,
            'publicUrl' => $publicUrl,
            'footerDark' => (bool) $event->footer_dark,
            'eventOptions' => $event->kind?->value ?? $event->kind,
        ])->render();

        // Footer HTML (mPDF SetHTMLFooter) — depends on event_options.
        $isConstancia = in_array($event->kind?->value ?? $event->kind, [1, '1', 'certificate'], true);

        if ($isConstancia) {
            $footer = '
            <table width="100%" class="footer">
                <tr>
                    <td width="50%">
                        <p style="color: '.$color.'">
                            Facultad de Estudios Superiores Iztacala<br />
                            Universidad Nacional Autónoma de México<br />
                            <cite>constancias@iztacala.unam.mx</cite>
                        </p>
                    </td>
                    <td width="50%" align="right">
                        <barcode code="'.$publicUrl.'" type="QR" class="barcode1" size="1.0" error="L" />
                    </td>
                </tr>
            </table>';
        } else {
            $footer = '
            <table width="100%" class="footer">
                <tr>
                    <td width="50%"></td>
                    <td width="50%" align="right">
                        <barcode code="'.$publicUrl.'" type="QR" class="barcode2" size="1.0" error="L" />
                    </td>
                </tr>
            </table>';
        }

        $defaultConfig = (new ConfigVariables)->getDefaults();
        $fontDirs = $defaultConfig['fontDir'];
        $defaultFontConfig = (new FontVariables)->getDefaults();
        $fontData = $defaultFontConfig['fontdata'];

        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'Letter-L',
            'tempDir' => $tempDir,
            'fontDir' => array_merge($fontDirs, [resource_path('fonts')]),
            'fontdata' => $fontData + [
                'coneria-script' => ['R' => 'ConeriaScript.ttf'],
                'anantha' => ['R' => 'Anantha.ttf'],
            ],
        ]);

        $mpdf->SetAuthor('UNAM, FES Iztacala');
        $mpdf->SetCreator('Coordinación de Educación a Distancia, FES Iztacala, UNAM');
        $mpdf->SetKeywords('constancia,SUAyED,psicologia,iztacala,unam');
        $mpdf->SetProtection(['print']);

        $mpdf->SetHTMLHeader('');
        $mpdf->SetHTMLFooter($footer);

        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }

    /** URL pública (base configurable) que se codifica en el QR del PDF. */
    public function publicUrl(Certificate $certificate): string
    {
        return rtrim((string) config('constancias.public_base_url'), '/').'/certificate/pdf/'.$certificate->folio;
    }
}
