{{--
    Informe de incidencias por periodo (dompdf). PDF complejo del sprint 7: resumen con barras por
    estado, lo que sigue pendiente, ranking, secciones por espacio con subtotales y el detalle en
    página nueva. Cabecera, pie y estilos comunes, en pdf/partials.
--}}
@php
    $hours = fn (?float $value): string => $value === null ? '—' : number_format($value, 1, ',', '.').' h';
    $share = fn (int $part, int $total): float => $total === 0 ? 0.0 : round($part / $total * 100, 1);
    $statuses = \App\Enums\IncidentStatus::cases();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Informe de incidencias') }}</title>
    @include('pdf.partials.report-styles')
</head>
<body>
    @include('pdf.partials.report-frame', ['title' => __('Informe de incidencias')])

    <h1>{{ __('Informe de incidencias') }}</h1>
    <p class="muted">
        {{ __('Periodo') }}: {{ $report->from->format('d/m/Y') }} – {{ $report->to->format('d/m/Y') }}
        · {{ __('Espacio') }}: {{ $space ?? __('Todos') }}
    </p>

    <table class="cards">
        <tr>
            <td><span class="value">{{ $report->stats->total }}</span>{{ __('Abiertas en el periodo') }}</td>
            <td><span class="value">{{ $report->stats->pending() }}</span>{{ __('De ellas, sin resolver') }}</td>
            <td><span class="value">{{ $hours($report->stats->averageHours) }}</span>{{ __('Tiempo medio de resolución') }}</td>
            <td><span class="value">{{ $report->pendingTotal }}</span>{{ __('Pendientes en total') }}</td>
        </tr>
    </table>

    <p class="muted">{{ __('Cuentan las incidencias abiertas en el periodo, con su estado actual. El tiempo de resolución va desde que se abren hasta que se marcan como resueltas.') }}</p>

    <h2>{{ __('Por estado') }}</h2>

    <table>
        <thead>
            <tr>
                <th>{{ __('Estado') }}</th>
                <th class="right">{{ __('Incidencias') }}</th>
                <th class="right">%</th>
                <th style="width: 45%;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($statuses as $status)
                @php($part = $share($report->stats->byStatus[$status->value], $report->stats->total))
                <tr>
                    <td>{{ $status->label() }}</td>
                    <td class="right">{{ $report->stats->byStatus[$status->value] }}</td>
                    <td class="right">{{ number_format($part, 1, ',', '.') }} %</td>
                    <td><div class="bar"><span style="width: {{ $part }}%;"></span></div></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>{{ __('Pendientes más antiguas') }}</h2>

    @if ($report->pending->isEmpty())
        <p class="muted">{{ __('No queda ninguna incidencia sin resolver.') }}</p>
    @else
        <p class="muted">{{ __('Incluye las abiertas antes del periodo. Se muestran :shown de :total.', ['shown' => $report->pending->count(), 'total' => $report->pendingTotal]) }}</p>
        <table>
            <thead>
                <tr>
                    <th>{{ __('Abierta') }}</th>
                    <th>{{ __('Incidencia') }}</th>
                    <th>{{ __('Recurso') }}</th>
                    <th>{{ __('Estado') }}</th>
                    <th class="right">{{ __('Días abierta') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->pending as $incident)
                    <tr>
                        <td>{{ $incident->created_at->format('d/m/Y') }}</td>
                        <td>{{ $incident->title }}</td>
                        <td>{{ $incident->resource->space->name }} · {{ $incident->resource->name }}</td>
                        <td>{{ $incident->status->label() }}</td>
                        <td class="right">{{ (int) $incident->created_at->diffInDays($generatedAt) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($report->incidents->isEmpty())
        <p>{{ __('No se abrió ninguna incidencia en el periodo.') }}</p>
    @else
        <h2>{{ __('Recursos con más incidencias') }}</h2>

        <table>
            <thead>
                <tr>
                    <th style="width: 5%;">#</th>
                    <th>{{ __('Recurso') }}</th>
                    <th>{{ __('Espacio') }}</th>
                    <th class="right">{{ __('Incidencias') }}</th>
                    <th style="width: 30%;"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->top as $position => $row)
                    <tr>
                        <td>{{ $position + 1 }}</td>
                        <td>{{ $row['resource']->name }}</td>
                        <td>{{ $row['resource']->space->name }}</td>
                        <td class="right">{{ $row['stats']->total }}</td>
                        <td><div class="bar"><span style="width: {{ $share($row['stats']->total, $report->top[0]['stats']->total) }}%;"></span></div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2>{{ __('Por espacio y recurso') }}</h2>

        <table>
            <thead>
                <tr>
                    <th>{{ __('Recurso') }}</th>
                    @foreach ($statuses as $status)
                        <th class="right">{{ $status->label() }}</th>
                    @endforeach
                    <th class="right">{{ __('Total') }}</th>
                    <th class="right">{{ __('Resolución') }}</th>
                </tr>
            </thead>
            @foreach ($report->spaces as $group)
                <tbody>
                    <tr>
                        <td colspan="7"><strong>{{ $group['space'] }}</strong></td>
                    </tr>
                    @foreach ($group['rows'] as $row)
                        <tr>
                            <td>{{ $row['resource']->name }}</td>
                            @foreach ($statuses as $status)
                                <td class="right">{{ $row['stats']->byStatus[$status->value] }}</td>
                            @endforeach
                            <td class="right">{{ $row['stats']->total }}</td>
                            <td class="right">{{ $hours($row['stats']->averageHours) }}</td>
                        </tr>
                    @endforeach
                    <tr class="subtotal">
                        <td>{{ __('Subtotal :space', ['space' => $group['space']]) }}</td>
                        @foreach ($statuses as $status)
                            <td class="right">{{ $group['stats']->byStatus[$status->value] }}</td>
                        @endforeach
                        <td class="right">{{ $group['stats']->total }}</td>
                        <td class="right">{{ $hours($group['stats']->averageHours) }}</td>
                    </tr>
                </tbody>
            @endforeach
            <tbody>
                <tr class="subtotal">
                    <td>{{ __('Total') }}</td>
                    @foreach ($statuses as $status)
                        <td class="right">{{ $report->stats->byStatus[$status->value] }}</td>
                    @endforeach
                    <td class="right">{{ $report->stats->total }}</td>
                    <td class="right">{{ $hours($report->stats->averageHours) }}</td>
                </tr>
            </tbody>
        </table>

        <h2 class="new-page">{{ __('Detalle de las incidencias') }}</h2>

        <table>
            <thead>
                <tr>
                    <th>{{ __('Abierta') }}</th>
                    <th>{{ __('Incidencia') }}</th>
                    <th>{{ __('Recurso') }}</th>
                    <th>{{ __('Autor') }}</th>
                    <th>{{ __('Estado') }}</th>
                    <th class="right">{{ __('Resolución') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->incidents as $incident)
                    <tr>
                        <td>{{ $incident->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $incident->title }}</td>
                        <td>{{ $incident->resource->space->name }} · {{ $incident->resource->name }}</td>
                        <td>{{ $incident->user->name }}</td>
                        <td>{{ $incident->status->label() }}</td>
                        <td class="right">{{ $hours(\App\Services\Incidents\IncidentStats::resolutionHours($incident)) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
