<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ config('app.name') }}</title></head>
{{-- Estilos en línea y tablas: es lo que entienden los programas de correo --}}
<body style="margin:0;padding:0;background:#f2f3f8;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f3f8;"><tr><td align="center" style="padding:32px 16px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:460px;background:#ffffff;border-radius:18px;font-family:-apple-system,'Segoe UI',Roboto,Arial,sans-serif;color:#1b1d2a;">
        <tr><td style="padding:22px 28px;background:#0b0c16;border-radius:18px 18px 0 0;color:#ffffff;font-size:16px;font-weight:600;">{{ config('app.name') }}</td></tr>
        <tr><td style="padding:28px;">
            <p style="margin:0 0 10px;font-size:20px;font-weight:600;">{{ $saludo }}</p>
            <p style="margin:0 0 22px;font-size:15px;line-height:1.55;color:#4a4e63;">{{ $motivo }}</p>
            <p style="margin:0 0 22px;padding:18px 0;border-radius:12px;background:#eef0ff;text-align:center;font-family:Consolas,Menlo,monospace;font-size:34px;font-weight:700;letter-spacing:8px;color:#1b1d2a;">{{ $codigo }}</p>
            <p style="margin:0 0 8px;font-size:14px;line-height:1.55;color:#4a4e63;">Vence en {{ $minutos }} minutos. No se lo des a nadie: nunca te lo vamos a pedir.</p>
            <p style="margin:0;font-size:14px;line-height:1.55;color:#4a4e63;">{{ $siNo }}</p>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
