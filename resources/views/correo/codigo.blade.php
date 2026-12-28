<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>{{ config('app.name') }}</title>
    <style>
        :root { color-scheme: dark; supported-color-schemes: dark; }
        @media (max-width: 480px) {
            .caja { padding-left: 22px !important; padding-right: 22px !important; }
            .titulo { font-size: 27px !important; }
            .codigo { font-size: 40px !important; letter-spacing: 7px !important; padding-left: 7px !important; }
        }
    </style>
</head>
{{-- Estilos en línea, tablas y la portada adjunta: es lo que entienden los programas de correo.
     El código va como texto seguido, no en cuadros sueltos, para poder copiarlo de un toque. --}}
<body style="margin:0;padding:0;background-color:#06060f;">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">{{ $motivo }} Vence en {{ $minutos }} minutos.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#06060f" style="background-color:#06060f;"><tr><td align="center" style="padding:28px 12px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#0e0c20" style="max-width:560px;background-color:#0e0c20;border-radius:28px;overflow:hidden;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
        <tr><td style="padding:0;font-size:0;line-height:0;">
            <img src="{{ $message->embed($portada) }}" width="560" alt="{{ config('app.name') }}" style="display:block;width:100%;height:auto;border:0;border-radius:28px 28px 0 0;color:#ffffff;font-size:20px;line-height:60px;text-align:center;">
        </td></tr>
        <tr><td class="caja" align="center" style="padding:14px 44px 0;">
            <p style="margin:0 0 10px;font-size:15px;line-height:1.4;color:{{ $color }};">{{ $saludo }}</p>
            <h1 class="titulo" style="margin:0 0 12px;font-size:32px;line-height:1.15;font-weight:700;letter-spacing:-.5px;color:#ffffff;">{{ $titulo }}</h1>
            <p style="margin:0 0 28px;font-size:16px;line-height:1.55;color:#bdbbd6;">{{ $motivo }}</p>
        </td></tr>
        <tr><td class="caja" style="padding:0 44px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
                <td class="codigo" align="center" bgcolor="{{ $color }}" style="padding:26px 0 26px 12px;border-radius:20px;background-color:{{ $color }};background-image:{{ $degradado }};font-family:'SF Mono',Consolas,Menlo,'Roboto Mono',monospace;font-size:52px;line-height:1.1;font-weight:700;letter-spacing:12px;white-space:nowrap;color:#17112f;">{{ $codigo }}</td>
            </tr></table>
        </td></tr>
        <tr><td class="caja" align="center" style="padding:18px 44px 32px;">
            <p style="margin:0;font-size:15px;line-height:1.5;color:#bdbbd6;">Vence en <strong style="color:#ffffff;">{{ $minutos }} minutos</strong> y sirve una sola vez.</p>
        </td></tr>
        <tr><td class="caja" style="padding:0 44px 36px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
                <td align="center" style="padding:24px 0 0;border-top:1px solid #2a2747;font-size:14px;line-height:1.6;color:#9795b5;">
                    <strong style="color:#e6e4f7;">No se lo des a nadie:</strong> nunca te lo vamos a pedir.<br>{{ $siNo }}
                </td>
            </tr></table>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
