{{--
    Resumen de espacios para el responsable (dompdf). PDF complejo del sprint 7: portada con los
    totales y la comparación con el periodo anterior, tabla de espacios y una página por espacio con
    sus recursos. Cabecera, pie, estilos y tabla de comparación, en pdf/partials.
--}}
@php
    $money = fn (int $cents): string => number_format($cents / 100, 2, ',', '.').' €';
    $percent = fn (float $value): string => number_format($value, 2, ',', '.').' %';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Resumen de espacios') }}</title>
    @include('pdf.partials.report-styles')
</head>
<body>
    @include('pdf.partials.report-frame', ['title' => __('Resumen de espacios')])

    <h1>{{ __('Resumen de espacios') }}</h1>
    <p class="muted">
        {{ __('Periodo') }}: {{ $report->from->format('d/m/Y') }} – {{ $report->to->format('d/m/Y') }}
        · {{ __('Periodo anterior') }}: {{ $report->previousFrom->format('d/m/Y') }} – {{ $report->previousTo->format('d/m/Y') }}
        · {{ __('Espacio') }}: {{ $space ?? __('Todos') }}
    </p>

    <table class="cards">
        <tr>
            <td><span class="value">{{ $percent($report->current->occupancy()) }}</span>{{ __('Ocupación') }}</td>
            <td><span class="value">{{ $money($report->current->revenue) }}</span>{{ __('Ingresos') }}</td>
            <td><span class="value">{{ $report->current->bookings }}</span>{{ __('Reservas pagadas') }}</td>
            <td><span class="value">{{ $report->current->incidents }}</span>{{ __('Incidencias abiertas') }}</td>
        </tr>
    </table>

    <h2>{{ __('Comparación con el periodo anterior') }}</h2>
    @include('pdf.partials.comparison', ['current' => $report->current, 'previous' => $report->previous])

    <p class="muted">{{ __('Los ingresos suman el precio de las franjas confirmadas o completadas que empiezan en el periodo; la ocupación incluye también las pendientes de pago con la retención vigente.') }}</p>

    @if ($report->spaces === [])
        <p>{{ __('No hay recursos que mostrar.') }}</p>
    @else
        <h2>{{ __('Espacios') }}</h2>

        <table>
            <thead>
                <tr>
                    <th>{{ __('Espacio') }}</th>
                    <th class="right">{{ __('Ocupación') }}</th>
                    <th class="right">{{ __('Ingresos') }}</th>
                    <th class="right">{{ __('Reservas pagadas') }}</th>
                    <th class="right">{{ __('Incidencias') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->spaces as $group)
                    <tr>
                        <td>{{ $group['space'] }}</td>
                        <td class="right">{{ $percent($group['current']->occupancy()) }}</td>
                        <td class="right">{{ $money($group['current']->revenue) }}</td>
                        <td class="right">{{ $group['current']->bookings }}</td>
                        <td class="right">{{ $group['current']->incidents }}</td>
                    </tr>
                @endforeach
                <tr class="subtotal">
                    <td>{{ __('Total') }}</td>
                    <td class="right">{{ $percent($report->current->occupancy()) }}</td>
                    <td class="right">{{ $money($report->current->revenue) }}</td>
                    <td class="right">{{ $report->current->bookings }}</td>
                    <td class="right">{{ $report->current->incidents }}</td>
                </tr>
            </tbody>
        </table>
        <p class="muted">{{ __('Una reserva con recursos de varios espacios cuenta en cada uno, pero solo una vez en el total.') }}</p>

        @foreach ($report->spaces as $group)
            <h2 class="new-page">{{ $group['space'] }}</h2>
            @include('pdf.partials.comparison', ['current' => $group['current'], 'previous' => $group['previous']])

            <h2>{{ __('Recursos') }}</h2>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Recurso') }}</th>
                        <th>{{ __('Tipo') }}</th>
                        <th class="right">{{ __('Reservadas (h)') }}</th>
                        <th class="right">{{ __('Ocupación') }}</th>
                        <th style="width: 18%;"></th>
                        <th class="right">{{ __('Ingresos') }}</th>
                        <th class="right">{{ __('Incidencias') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['rows'] as $row)
                        <tr>
                            <td>{{ $row['resource']->name }}@unless ($row['resource']->active) <span class="muted">({{ __('inactivo') }})</span>@endunless</td>
                            <td>{{ $row['resource']->type->label() }}</td>
                            <td class="right">{{ number_format($row['occupancy']->bookedHours, 2, ',', '.') }}</td>
                            <td class="right">{{ $percent($row['occupancy']->percentage()) }}</td>
                            <td><div class="bar"><span style="width: {{ min(100, $row['occupancy']->percentage()) }}%;"></span></div></td>
                            <td class="right">{{ $money($row['revenue']) }}</td>
                            <td class="right">{{ $row['incidents'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="subtotal">
                        <td colspan="2">{{ __('Subtotal :space', ['space' => $group['space']]) }}</td>
                        <td class="right">{{ number_format($group['current']->bookedHours, 2, ',', '.') }}</td>
                        <td class="right">{{ $percent($group['current']->occupancy()) }}</td>
                        <td></td>
                        <td class="right">{{ $money($group['current']->revenue) }}</td>
                        <td class="right">{{ $group['current']->incidents }}</td>
                    </tr>
                </tbody>
            </table>
        @endforeach
    @endif
</body>
</html>
