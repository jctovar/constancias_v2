<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <style>
        body {
            background-image: url("{{ $templatePath }}");
            background-image-resize: 1;
            margin-top: 100px;
            font-family: sans-serif;
        }
        .center { text-align: center; }
        .header { height: 100px; }
        .title_1 { padding: 10px; font-weight: bold; font-size: 32px; color: #aa3a09; }
        .footer { font-size: 8px; padding: 12px; vertical-align: bottom; margin-left: 100px; }
        .right { text-align: right; }
        .box { border-style: none; border-width: 2px; border-color: #000000; padding: 12px; }
        .ccp { font-size: 7px; }
        .texto { font-size: 18px !important; text-align: center; margin-left: 100px; margin-right: 100px; font-style: oblique; }
        .signature img { display: block; margin-left: auto; margin-right: auto; }
        .signature table { margin-left: auto; margin-right: auto; margin-top: 14px; }
        .signature td { font-size: 10px; color: black; text-align: center; padding-left: 15px; padding-right: 15px; }
        .a_e { height: 80px; }
        .recipient { font-weight: bold; font-size: 24px; font-family: serif; color: #155584; padding: 20px; text-transform: uppercase; font-style: oblique; }
        .barcode1 { float: right; }
        .barcode2 { padding-right: 40px; }
        .sign_job { font-size: 9px; color: #333333; font-family: sans-serif; }
    </style>
</head>
<body>
    <div class="header"></div>
    <div class="box">
        <div class="center">
            <div class="title_1">{{ $label }}</div>
            <div class="recipient">{{ $username }}</div>
        </div>
        <div class="texto">{!! $text !!}</div>
    </div>
    <div class="center">
        <p><strong><i>&quot;POR MI RAZA HABLARA EL ESP&Iacute;RITU&quot;</i></strong><br>
        Los Reyes Iztacala, {{ $date }}.</p>
        <div class="signature">
            <table><tr>
            @foreach ($signers as $signer)
                <td>
                    <barcode code="BEGIN:VCARD&#10;VERSION:4.0&#10;FN:{{ $signer->name }}&#10;ORG:{{ $signer->job_title }}&#10;EMAIL:{{ strtolower($signer->email) }}&#10;TEL;WORK;VOICE:5556231344&#10;URL:https://suayed.iztacala.unam.mx/&#10;END:VCARD&#10;" type="QR" class="barcode1" size="1.2" error="L" /><br />
                    {{ $signer->name }}<br />
                    <span class="sign_job">{{ $signer->job_title }}</span>
                </td>
            @endforeach
            </tr></table>
        </div>
    </div>
</body>
</html>
