{{--
    Confirmación de reserva (dompdf). Es el PDF sencillo del sprint 7: una página, sin cálculos. Mismo
    estilo que la factura: CSS en línea y tablas, porque dompdf no entiende Tailwind.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Confirmación de la reserva n.º :id', ['id' => $booking->id]) }}</title>
    @include('pdf.partials.document-styles')
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <h1>{{ config('app.name') }}</h1>
                <span class="muted">{{ __('Reserva de espacios de trabajo') }}</span>
            </td>
            <td class="right">
                <h1>{{ __('Confirmación de reserva') }}</h1>
                <strong>{{ __('N.º') }} {{ $booking->id }}</strong><br>
                <span class="muted">{{ __('Emitida el') }} {{ $generatedAt->format('d/m/Y H:i') }}</span>
            </td>
        </tr>
    </table>

    <table class="header">
        <tr>
            <td>
                <strong>{{ __('Reservado por') }}</strong><br>
                {{ $booking->user->name }}<br>
                <span class="muted">{{ $booking->user->email }}</span>
            </td>
            <td class="right">
                <strong>{{ __('Fecha') }}:</strong> {{ $booking->date->format('d/m/Y') }}<br>
                <strong>{{ __('Estado') }}:</strong> {{ $booking->status->label() }}
            </td>
        </tr>
    </table>

    <h2>{{ __('Recursos reservados') }}</h2>

    <table class="data">
        <thead>
            <tr>
                <th>{{ __('Recurso') }}</th>
                <th>{{ __('Espacio y ubicación') }}</th>
                <th>{{ __('Día') }}</th>
                <th>{{ __('Horario') }}</th>
                <th class="right">{{ __('Precio') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($booking->resources as $resource)
                <tr>
                    <td>{{ $resource->name }}<br><span class="muted">{{ $resource->type->label() }}</span></td>
                    <td>{{ $resource->space->name }}<br><span class="muted">{{ $resource->space->location }}</span></td>
                    <td>{{ $resource->pivot->start_at->format('d/m/Y') }}</td>
                    <td>{{ $resource->pivot->start_at->format('H:i') }}–{{ $resource->pivot->end_at->format('H:i') }}</td>
                    <td class="right">{{ number_format((float) $resource->pivot->precio_final, 2, ',', '.') }} €</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="summary">
        <tr class="total">
            <td>{{ __('Total') }}</td>
            <td class="right">{{ number_format((float) $booking->total, 2, ',', '.') }} €</td>
        </tr>
    </table>

    @if ($booking->status === \App\Enums\BookingStatus::Confirmed)
        <h2>{{ __('Cancelación') }}</h2>
        <p>{{ __('Se puede cancelar hasta el :date a las :time.', ['date' => $cancelBefore->format('d/m/Y'), 'time' => $cancelBefore->format('H:i')]) }}</p>
    @endif

    <p class="muted">{{ __('Presenta este documento en recepción. No es una factura.') }}</p>
</body>
</html>
