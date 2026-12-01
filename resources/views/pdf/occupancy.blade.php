{{--
    Informe de ocupación por periodo (dompdf). Es el PDF complejo del sprint 6: portada con resumen,
    secciones por espacio con subtotales, ranking, desglose por día, cabecera de tabla que se repite
    en cada página (thead como table-header-group) y pie con número de página.
    dompdf no procesa Tailwind: CSS sencillo en línea y maquetación con tablas.
--}}
@php
    $hours = fn (float $value): string => number_format($value, 2, ',', '.');
    $percent = fn (float $value): string => number_format($value, 2, ',', '.').' %';
    $pct = fn (float $booked, float $available): float => \App\Services\Occupancy\OccupancyReport::percentageOf($booked, $available);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Informe de ocupación') }}</title>
    <style>
        @page { margin: 2.2cm 1.6cm 2cm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111827; }
        header { position: fixed; top: -1.5cm; left: 0; right: 0; font-size: 8pt; color: #6b7280; border-bottom: 1px solid #e5e7eb; }
        footer { position: fixed; bottom: -1.3cm; left: 0; right: 0; font-size: 8pt; color: #6b7280; text-align: right; }
        footer .page:after { content: "{{ __('Página') }} " counter(page) " {{ __('de') }} " counter(pages); }
        h1 { font-size: 18pt; margin: 0 0 4pt; }
        h2 { font-size: 12pt; margin: 16pt 0 6pt; }
        .muted { color: #4b5563; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { text-align: left; border-bottom: 1px solid #9ca3af; padding: 3pt 4pt; background: #f3f4f6; }
        td { border-bottom: 1px solid #e5e7eb; padding: 3pt 4pt; }
        tr.subtotal td { font-weight: bold; background: #f9fafb; border-top: 1px solid #9ca3af; }
        .cards td { width: 25%; border: 1px solid #e5e7eb; padding: 8pt; text-align: center; }
        .cards .value { font-size: 14pt; font-weight: bold; display: block; }
        .bar { height: 7pt; background: #e5e7eb; width: 100%; }
        .bar span { display: block; height: 7pt; background: #374151; }
        .section { page-break-inside: auto; }
        .new-page { page-break-before: always; }
    </style>
</head>
<body>
    <header>
        {{ config('app.name') }} · {{ __('Informe de ocupación') }} · {{ $report->from->format('d/m/Y') }} – {{ $report->to->format('d/m/Y') }}
    </header>
    <footer>
        <span class="muted" style="float: left;">{{ __('Generado el :date por :name', ['date' => $generatedAt->format('d/m/Y H:i'), 'name' => $user->name]) }}</span>
        <span class="page"></span>
    </footer>

    <h1>{{ __('Informe de ocupación') }}</h1>
    <p class="muted">
        {{ __('Periodo') }}: {{ $report->from->format('d/m/Y') }} – {{ $report->to->format('d/m/Y') }}
        ({{ trans_choice('{1} :count día|[2,*] :count días', count($report->days)) }})
        · {{ __('Espacio') }}: {{ $space ?? __('Todos') }}
    </p>

    <table class="cards">
        <tr>
            <td><span class="value">{{ $hours($report->bookedHours) }} h</span>{{ __('Horas reservadas') }}</td>
            <td><span class="value">{{ $hours($report->availableHours) }} h</span>{{ __('Horas disponibles') }}</td>
            <td><span class="value">{{ $percent($report->percentage()) }}</span>{{ __('Ocupación') }}</td>
            <td><span class="value">{{ $report->bookings }}</span>{{ __('Reservas') }}</td>
        </tr>
    </table>

    <p class="muted">{{ __('Cuentan las reservas pendientes con la retención vigente, las confirmadas y las completadas. Cada franja cuenta solo por la parte que cae dentro del periodo y del horario del espacio.') }}</p>

    @if ($report->spaces === [])
        <p>{{ __('No hay recursos que mostrar.') }}</p>
    @else
        <h2>{{ __('Recursos más ocupados') }}</h2>

        @if ($report->top === [])
            <p class="muted">{{ __('No hay reservas en el periodo.') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th style="width: 5%;">#</th>
                        <th>{{ __('Recurso') }}</th>
                        <th>{{ __('Espacio') }}</th>
                        <th class="right">{{ __('Ocupación') }}</th>
                        <th style="width: 30%;"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report->top as $position => $row)
                        <tr>
                            <td>{{ $position + 1 }}</td>
                            <td>{{ $row['resource']->name }}</td>
                            <td>{{ $row['resource']->space->name }}</td>
                            <td class="right">{{ $percent($row['occupancy']->percentage()) }}</td>
                            <td><div class="bar"><span style="width: {{ min(100, $row['occupancy']->percentage()) }}%;"></span></div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>{{ __('Ocupación por espacio y recurso') }}</h2>

        <table>
            <thead>
                <tr>
                    <th>{{ __('Recurso') }}</th>
                    <th>{{ __('Tipo') }}</th>
                    <th class="right">{{ __('Reservadas (h)') }}</th>
                    <th class="right">{{ __('Disponibles (h)') }}</th>
                    <th class="right">{{ __('Ocupación') }}</th>
                    <th style="width: 22%;"></th>
                </tr>
            </thead>
            @foreach ($report->spaces as $group)
                <tbody>
                    <tr>
                        <td colspan="6"><strong>{{ $group['space'] }}</strong></td>
                    </tr>
                    @foreach ($group['rows'] as $row)
                        <tr>
                            <td>{{ $row['resource']->name }}@unless ($row['resource']->active) <span class="muted">({{ __('inactivo') }})</span>@endunless</td>
                            <td>{{ $row['resource']->type->label() }}</td>
                            <td class="right">{{ $hours($row['occupancy']->bookedHours) }}</td>
                            <td class="right">{{ $hours($row['occupancy']->availableHours) }}</td>
                            <td class="right">{{ $percent($row['occupancy']->percentage()) }}</td>
                            <td><div class="bar"><span style="width: {{ min(100, $row['occupancy']->percentage()) }}%;"></span></div></td>
                        </tr>
                    @endforeach
                    <tr class="subtotal">
                        <td colspan="2">{{ __('Subtotal :space', ['space' => $group['space']]) }}</td>
                        <td class="right">{{ $hours($group['booked']) }}</td>
                        <td class="right">{{ $hours($group['available']) }}</td>
                        <td class="right">{{ $percent($pct($group['booked'], $group['available'])) }}</td>
                        <td></td>
                    </tr>
                </tbody>
            @endforeach
            <tbody>
                <tr class="subtotal">
                    <td colspan="2">{{ __('Total') }}</td>
                    <td class="right">{{ $hours($report->bookedHours) }}</td>
                    <td class="right">{{ $hours($report->availableHours) }}</td>
                    <td class="right">{{ $percent($report->percentage()) }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <h2 class="new-page">{{ __('Desglose por día') }}</h2>

        <table>
            <thead>
                <tr>
                    <th>{{ __('Día') }}</th>
                    <th class="right">{{ __('Reservadas (h)') }}</th>
                    <th class="right">{{ __('Disponibles (h)') }}</th>
                    <th class="right">{{ __('Ocupación') }}</th>
                    <th style="width: 30%;"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->days as $day)
                    @php($dayPct = $pct($day['booked'], $day['available']))
                    <tr>
                        <td>{{ $day['day']->translatedFormat('D d/m/Y') }}</td>
                        <td class="right">{{ $hours($day['booked']) }}</td>
                        <td class="right">{{ $hours($day['available']) }}</td>
                        <td class="right">{{ $day['available'] > 0 ? $percent($dayPct) : '—' }}</td>
                        <td><div class="bar"><span style="width: {{ min(100, $dayPct) }}%;"></span></div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
