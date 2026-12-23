<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cronograma de cierre</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:32px 16px">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:white;border-radius:16px;overflow:hidden">
                    <tr>
                        <td style="padding:28px 40px;text-align:center;border-bottom:1px solid #e2e8f0">
                            <img src="{{ config('app.url') }}/images/logo-login.png" alt="ColvaOne" width="170" style="display:block;margin:0 auto;border:0">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px 40px">
                            <p style="margin:0 0 8px;color:#2563eb;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.4px">
                                Cronograma de cierre contable · Actualización de estado
                            </p>
                            <h1 style="font-size:21px;line-height:1.35;color:#1e293b;margin:0 0 12px">{{ $activity->concepto }}</h1>
                            <p style="font-size:14px;line-height:1.6;color:#475569;margin:0 0 22px">
                                Hola,<br>
                                La actividad <strong>«{{ $activity->concepto }}»</strong>, correspondiente al mes de <strong>{{ $month }} de {{ $year }}</strong>, ha cambiado de estado.
                            </p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:24px">
                                <tr>
                                    <td style="padding:18px">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                            <tr>
                                                <td style="padding:7px 0;color:#94a3b8;font-size:12px">Estado anterior</td>
                                                <td align="right" style="padding:7px 0;color:#1e293b;font-size:14px;font-weight:600">{{ $previousStatus }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding:7px 0;color:#94a3b8;font-size:12px">Nuevo estado</td>
                                                <td align="right" style="padding:7px 0;color:#123f6e;font-size:14px;font-weight:700">{{ $newStatus }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding:7px 0;color:#94a3b8;font-size:12px">Modificado por</td>
                                                <td align="right" style="padding:7px 0;color:#1e293b;font-size:14px;font-weight:600">{{ $changedBy }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding:7px 0;color:#94a3b8;font-size:12px">Fecha y hora del cambio</td>
                                                <td align="right" style="padding:7px 0;color:#1e293b;font-size:14px;font-weight:600">{{ $changedAtText }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding:7px 0;color:#94a3b8;font-size:12px">Período contable</td>
                                                <td align="right" style="padding:7px 0;color:#1e293b;font-size:14px;font-weight:600">{{ \Illuminate\Support\Str::ucfirst($month) }} {{ $year }}</td>
                                            </tr>
                                            @if($deadline->fecha_vencimiento)
                                                <tr>
                                                    <td style="padding:7px 0;color:#94a3b8;font-size:12px">Fecha de vencimiento</td>
                                                    <td align="right" style="padding:7px 0;color:#1e293b;font-size:14px;font-weight:600">{{ \App\Models\ClosingDeadline::spanishDate($deadline->fecha_vencimiento) }}</td>
                                                </tr>
                                                @if($deadline->fecha_vencimiento_2)
                                                    <tr>
                                                        <td style="padding:7px 0;color:#94a3b8;font-size:12px">Segunda fecha</td>
                                                        <td align="right" style="padding:7px 0;color:#1e293b;font-size:14px;font-weight:600">{{ \App\Models\ClosingDeadline::spanishDate($deadline->fecha_vencimiento_2) }}</td>
                                                    </tr>
                                                @endif
                                            @endif
                                            <tr>
                                                <td style="padding:7px 0;color:#94a3b8;font-size:12px">Responsable(s)</td>
                                                <td align="right" style="padding:7px 0;color:#1e293b;font-size:14px;font-weight:600">{{ $activity->responsibleNames(', ') ?: '-' }}</td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $url }}" style="display:inline-block;background:#123f6e;color:white;text-decoration:none;font-size:14px;font-weight:700;padding:14px 28px;border-radius:10px">Ver cronograma</a>
                                    </td>
                                </tr>
                            </table>

                            <p style="font-size:12px;color:#94a3b8;margin:24px 0 0;text-align:center">
                                Si el botón no funciona, copia este enlace:<br>
                                <a href="{{ $url }}" style="color:#123f6e;word-break:break-all">{{ $url }}</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#f8fafc;padding:18px 40px;text-align:center;border-top:1px solid #e2e8f0">
                            <p style="font-size:12px;color:#94a3b8;margin:0">{{ config('app.name') }} - Financiera · Cronograma de cierre</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
