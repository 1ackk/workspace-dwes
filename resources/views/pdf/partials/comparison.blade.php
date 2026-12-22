{{-- Cifras del periodo frente al anterior. Espera $current y $previous (SpaceFigures). --}}
@php
    $number = fn (float $value, int $decimals = 2): string => \App\Support\Format::number($value, $decimals);
    $signed = fn (float $value, int $decimals, string $unit): string => (round($value, $decimals) > 0 ? '+' : '').$number($value, $decimals).$unit;
    $rows = [
        [__('Horas reservadas'), $current->bookedHours, $previous->bookedHours, 2, ' h'],
        [__('Ocupación'), $current->occupancy(), $previous->occupancy(), 2, ' %'],
        [__('Reservas pagadas'), $current->bookings, $previous->bookings, 0, ''],
        [__('Ingresos'), $current->revenue / 100, $previous->revenue / 100, 2, ' €'],
        [__('Facturado'), $current->invoiced / 100, $previous->invoiced / 100, 2, ' €'],
        [__('Ingresos por hora disponible'), $current->revenuePerAvailableHour(), $previous->revenuePerAvailableHour(), 2, ' €'],
        [__('Incidencias abiertas'), $current->incidents, $previous->incidents, 0, ''],
    ];
@endphp
<table>
    <thead>
        <tr>
            <th>{{ __('Indicador') }}</th>
            <th class="right">{{ __('Periodo') }}</th>
            <th class="right">{{ __('Anterior') }}</th>
            <th class="right">{{ __('Diferencia') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as [$label, $now, $before, $decimals, $unit])
            <tr>
                <td>{{ $label }}</td>
                <td class="right">{{ $number($now, $decimals).$unit }}</td>
                <td class="right">{{ $number($before, $decimals).$unit }}</td>
                <td class="right">{{ $signed($now - $before, $decimals, $unit) }}</td>
            </tr>
        @endforeach
        <tr>
            <td>{{ __('Tiempo medio de resolución') }}</td>
            <td class="right">{{ $current->resolutionHours === null ? '—' : $number($current->resolutionHours, 1).' h' }}</td>
            <td class="right">{{ $previous->resolutionHours === null ? '—' : $number($previous->resolutionHours, 1).' h' }}</td>
            <td class="right">{{ $current->resolutionHours === null || $previous->resolutionHours === null ? '—' : $signed($current->resolutionHours - $previous->resolutionHours, 1, ' h') }}</td>
        </tr>
    </tbody>
</table>
