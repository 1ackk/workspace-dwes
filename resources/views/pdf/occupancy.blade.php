{{--
    Informe de ocupación por periodo (dompdf). Es el PDF complejo del sprint 6: portada con resumen,
    secciones por espacio con subtotales, ranking, desglose por día, cabecera de tabla que se repite
    en cada página (thead como table-header-group) y pie con número de página.
    dompdf no procesa Tailwind: CSS sencillo en línea y maquetación con tablas.
--}}
@php
    $hours = fn (float $value): string => \App\Support\Format::number($value);
    $percent = fn (float $value): string => \App\Support\Format::number($value).' %';
    $pct = fn (float $booked, float $available): float => \App\Services\Occupancy\OccupancyReport::percentageOf($booked, $available);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Informe de ocupación') }}</title>
    @include('pdf.partials.report-styles')
</head>
<body>
    @include('pdf.partials.report-frame', ['title' => __('Informe de ocupación')])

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
                        <td style="white-space: nowrap;">{{ $day['day']->translatedFormat('D d/m/Y') }}</td>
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
