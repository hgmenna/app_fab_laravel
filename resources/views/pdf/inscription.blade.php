<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Comprobante de Inscripción</title>

    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #333;
            line-height: 1.3;
            font-size: 13px;
            margin: 20px;
        }

        .header-table {
            width: 100%;
            margin-bottom: 10px;
        }

        .header-table td {
            vertical-align: middle;
        }

        .logo {
            width: 65px;
        }

        .title {
            font-size: 18px;
            font-weight: bold;
            text-align: center;
        }

        .date {
            text-align: right;
            font-size: 12px;
            color: #555;
        }

        .container {
            width: 100%;
            border: 1px solid #e2e8f0;
            padding: 0;
            border-radius: 4px;
        }

        .header {
            background-color: #1e293b;
            color: white;
            padding: 12px;
            text-align: center;
        }

        .content {
            padding: 15px;
        }

        .label {
            font-weight: bold;
            color: #64748b;
            font-size: 10px;
            text-transform: uppercase;
        }

        .value {
            font-size: 14px;
            color: #1e293b;
            margin-bottom: 20px;
            font-weight: bold;
        }

        .status-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: bold;
        }

        .pendiente { background-color: #fef3c7; color: #92400e; }
        .aprobado { background-color: #d1fae5; color: #065f46; }
        .rechazado { background-color: #fee2e2; color: #991b1b; }

        .receipt-img {
            max-width: 100%;
            max-height: 400px;
            display: block;
            margin: 0 auto;
        }

        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            text-align: center;
            width: 100%;
        }

        .footer img {
            width: 70%;
            height: auto;
        }
    </style>
</head>

<body>

    {{-- ENCABEZADO --}}
    @php
        use app\Helpers\FabPath;
        $logoPath = FabPath::logo();
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 80px;">
                @if(file_exists($logoPath))
                    <img src="{{ $logoPath }}" class="logo">
                @endif
            </td>

            <td class="title">
                {{ config('app.name') }}
            </td>

            <td class="date">
                {{ now()->format(config('cliente.formato_fecha')) }}
            </td>
        </tr>
    </table>

    <div class="container">

        <div class="header">
            <h2 style="margin: 0;">Comprobante de Inscripción</h2>
            <p style="margin: 4px 0 0 0; font-size: 14px;">
                {{ $record->tournament->name }}
            </p>
        </div>

        <div class="content">

            {{-- TABLA HORIZONTAL: DATOS IZQUIERDA / COMPROBANTE DERECHA --}}
            <table width="100%" style="margin-top: 10px;">
                <tr>

                    {{-- IZQUIERDA --}}
                    <td width="45%" valign="top" style="padding-right: 10px;">

                        <div class="label">Modalidad</div>
                        <div class="value">{{ $record->tournamentModality?->modality?->name ?? 'Sin modalidad' }}</div>

                        @php($competitionCategories = $record->competitionCategories())
                        @foreach($record->participants as $participant)
                            <div class="label">Integrante {{ $loop->iteration }}</div>
                            <div class="value">
                                {{ $participant->player->full_name }}
                            </div>
                            <div class="label">Club</div>
                            <div class="value">
                                {{ $participant->player?->club?->name ?? 'Sin club' }}
                            </div>
                            <div class="label">Categoría</div>
                            <div class="value">
                                {{ $competitionCategories[$participant->player_id] ?? 'Sin categoría' }}
                            </div>
                        @endforeach

                        <div class="label">Horario</div>
                        <div class="value">
                            {{ $record->slot?->name ?? 'Sin horario asignado' }}
                        </div>

                        <div class="label">Estado</div>
                        <div class="value">
                            <span class="status-badge {{ $record->status }}">
                                {{ strtoupper($record->status) }}
                            </span>
                        </div>

                        @if($record->tournament?->contacts?->isNotEmpty())
                            <div class="label">Contactos del torneo</div>
                            @foreach($record->tournament->contacts as $contact)
                                <div class="value">{{ $contact->name }} · {{ $contact->phone }}</div>
                            @endforeach
                            @if($record->tournament->is_payment_enabled)
                                <div style="font-size: 10px; margin-top: 4px;">Contactos para consultas y envío de comprobantes.</div>
                            @endif
                        @endif
                    </td>

                    {{-- DERECHA: COMPROBANTE --}}
                    <td width="55%" valign="top" style="text-align: center;">

                        @if($comprobanteImagen && file_exists($comprobanteImagen))
                            <img src="file://{{ $comprobanteImagen }}" class="receipt-img">

                        @elseif($comprobantePdf && file_exists($comprobantePdf))
                            <embed src="file://{{ $comprobantePdf }}" type="application/pdf" width="100%" height="400px" />

                        @else
                            <p style="font-size: 12px; color: #991b1b;">
                                Comprobante no disponible
                            </p>
                        @endif

                    </td>

                </tr>
            </table>

        </div>
    </div>

    {{-- PIE --}}
    @php
        $footerPath = FabPath::footer();
    @endphp

    @if(file_exists($footerPath))
        <div class="footer">
            <img src="file://{{ $footerPath }}">
        </div>
    @endif

</body>
</html>
