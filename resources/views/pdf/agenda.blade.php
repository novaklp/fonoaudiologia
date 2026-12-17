<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Agenda {{ $viewMode === 'week' ? 'semanal' : 'diaria' }}</title>
<style>
@page { size: A4 {{ $viewMode === 'week' ? 'landscape' : 'portrait' }}; margin: 64pt 26pt 40pt; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #1e293b; line-height: 1.35; }
header { position: fixed; top: -46pt; left: 0; right: 0; height: 36pt; border-bottom: 1pt solid #cbd5e1; }
h1 { font-size: 14pt; margin: 0 0 2pt; color: #0f172a; }
.meta, small { font-size: 7.2pt; color: #475569; }
.legend { margin: 6pt 0 10pt; font-size: 7.2pt; }
.pill { display: inline-block; padding: 2pt 6pt; margin-right: 4pt; border-radius: 3pt; border: .5pt solid #cbd5e1; }
.tone-authorized { background: #ecfdf5; border-left: 3pt solid #059669; }
.tone-pending_auth { background: #fffbeb; border-left: 3pt solid #d97706; }
.tone-confirmed { background: #eff6ff; border-left: 3pt solid #2563eb; }
.tone-absent { background: #fef2f2; border-left: 3pt solid #dc2626; }
.tone-punctual { background: #f5f3ff; border-left: 3pt solid #7c3aed; }
.tone-break { background: #f1f5f9; border-left: 3pt solid #64748b; }
table { width: 100%; border-collapse: collapse; margin-bottom: 10pt; }
th, td { border: .5pt solid #cbd5e1; padding: 5pt 6pt; vertical-align: top; word-break: break-word; }
th { background: #eef2f6; text-align: left; font-size: 7.5pt; color: #334155; }
.day-title { font-size: 10pt; font-weight: bold; margin: 8pt 0 4pt; color: #0f172a; }
.time { white-space: nowrap; font-weight: bold; width: 16%; }
.status { white-space: nowrap; width: 20%; font-weight: bold; font-size: 7.5pt; }
.empty { color: #64748b; font-style: italic; margin: 4pt 0 10pt; }
</style>
</head>
<body>
<header>
    <h1>{{ $viewMode === 'week' ? 'Agenda semanal de atención' : 'Agenda diaria de atención' }}</h1>
    <p class="meta">Gestión Fono · Sede: {{ $clinicName }} · Generado {{ $generated->format('d/m/Y H:i') }} · {{ $viewMode === 'week' ? 'Semana del '.$weekStart->format('d/m/Y').' al '.$weekStart->addDays(6)->format('d/m/Y') : 'Fecha '.$anchor->format('d/m/Y') }}</p>
</header>

<div class="legend">
    <span class="pill tone-authorized">OS autorizada</span>
    <span class="pill tone-pending_auth">Esperando autorización</span>
    <span class="pill tone-confirmed">Asistencia confirmada</span>
    <span class="pill tone-absent">No asiste</span>
    <span class="pill tone-punctual">Turno puntual</span>
    <span class="pill tone-break">Descanso</span>
</div>

@foreach($days as $day)
    <div class="day-title">{{ $day['name'] }} {{ $day['date']->format('d/m/Y') }}</div>
    @if(empty($day['entries']))
        <p class="empty">Sin turnos ni novedades programadas.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Horario</th>
                    <th>Paciente / Espacio</th>
                    <th>Sede</th>
                    <th>Estado</th>
                    <th>Notas operativas</th>
                </tr>
            </thead>
            <tbody>
                @foreach($day['entries'] as $entry)
                    <tr class="tone-{{ $entry['tone'] }}">
                        <td class="time">{{ $entry['start'] }}–{{ $entry['end'] }}<br><small>{{ $entry['duration'] }} min</small></td>
                        <td><strong>{{ $entry['title'] }}</strong></td>
                        <td>{{ $entry['clinic_name'] ?: '—' }}</td>
                        <td class="status">{{ $entry['status_label'] }}</td>
                        <td>{{ $entry['note'] ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endforeach
</body>
</html>
