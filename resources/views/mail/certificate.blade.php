<!DOCTYPE html>
<html>
<body>
    <p>Estimado(a): <i>{{ $certificate->recipient_name }}</i></p>
    <p>Presente</p>
    <hr>
    <p>La Facultad de Estudios Superiores Iztacala, de la UNAM le envía una constancia. Si tuviera alguna duda o problema con esta constancia, puede ponerse en contacto por medio de correo electrónico a: {{ $certificate->event->contact_email }}.</p>
    <p>Puede descargar su constancia directamente dando clic <a href="{{ app(\App\Services\CertificatePdf::class)->publicUrl($certificate) }}">aquí</a>.</p>
    <br>
    <p><cite>-- Este es un sistema automatizado, evite responder. --</cite></p>
    <br>
    <p><b>Atentamente</b><br>
    <i>Constancias de la FES Iztacala</i></p>
</body>
</html>
