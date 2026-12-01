{{--
    Factura en PDF (dompdf). dompdf no ejecuta JavaScript ni entiende Tailwind: los estilos van en
    línea y con CSS sencillo (tablas, sin flex ni grid). DejaVu Sans es la fuente que trae dompdf con
    acentos y el símbolo del euro.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Factura :number', ['number' => $invoice->number]) }}</title>
    <style>
        @page { margin: 2cm 1.8cm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #111827; }
        h1 { font-size: 18pt; margin: 0 0 4pt; }
        h2 { font-size: 12pt; margin: 18pt 0 6pt; }
        .muted { color: #4b5563; }
        .header { width: 100%; margin-bottom: 18pt; }
        .header td { vertical-align: top; }
        .right { text-align: right; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { text-align: left; border-bottom: 1px solid #9ca3af; padding: 4pt; }
        table.data td { border-bottom: 1px solid #e5e7eb; padding: 4pt; }
        table.summary { margin-left: auto; margin-top: 12pt; }
        table.summary td { padding: 3pt 6pt; }
        .total { font-weight: bold; font-size: 11pt; }
        .overdue { color: #b91c1c; font-weight: bold; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <h1>{{ config('app.name') }}</h1>
                <span class="muted">{{ __('Reserva de espacios de trabajo') }}</span>
            </td>
            <td class="right">
                <h1>{{ __('Factura') }}</h1>
                <strong>{{ $invoice->number }}</strong><br>
                <span class="muted">{{ __('Emitida el') }} {{ $invoice->issued_at?->format('d/m/Y') ?? '—' }}</span>
            </td>
        </tr>
    </table>

    <table class="header">
        <tr>
            <td>
                <strong>{{ __('Cliente') }}</strong><br>
                {{ $invoice->user->name }}<br>
                <span class="muted">{{ $invoice->user->email }}</span>
            </td>
            <td class="right">
                <strong>{{ __('Periodo') }}:</strong> {{ $invoice->period_start->format('d/m/Y') }} – {{ $invoice->period_end->format('d/m/Y') }}<br>
                <strong>{{ __('Vencimiento') }}:</strong> {{ $invoice->due_at?->format('d/m/Y') ?? '—' }}<br>
                <strong>{{ __('Estado') }}:</strong> {{ $invoice->status->label() }}
                @if ($isOverdue)
                    <span class="overdue">· {{ __('Vencida') }}</span>
                @endif
            </td>
        </tr>
    </table>

    <h2>{{ __('Reservas') }}</h2>

    @if ($invoice->bookings->isEmpty())
        <p class="muted">{{ __('Esta factura no tiene reservas.') }}</p>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th>{{ __('Fecha') }}</th>
                    <th>{{ __('Recursos') }}</th>
                    <th>{{ __('Estado') }}</th>
                    <th class="right">{{ __('Total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->bookings as $booking)
                    <tr>
                        <td>{{ $booking->date->format('d/m/Y') }}</td>
                        <td>{{ $booking->resources->pluck('name')->join(', ') ?: '—' }}</td>
                        <td>{{ $booking->status->label() }}</td>
                        <td class="right">{{ number_format((float) $booking->total, 2, ',', '.') }} €</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="summary">
        <tr>
            <td>{{ __('Importe') }}</td>
            <td class="right">{{ number_format((float) $invoice->amount, 2, ',', '.') }} €</td>
        </tr>
        <tr>
            <td>{{ __('Pagado') }}</td>
            <td class="right">{{ number_format((float) $invoice->payments->where('status', \App\Enums\PaymentStatus::Completed)->sum('amount'), 2, ',', '.') }} €</td>
        </tr>
        <tr class="total">
            <td>{{ __('Saldo pendiente') }}</td>
            <td class="right">{{ number_format((float) $balance, 2, ',', '.') }} €</td>
        </tr>
    </table>

    <p class="muted">{{ __('El saldo pendiente es el total de las reservas no canceladas ni caducadas menos los pagos completados.') }}</p>
</body>
</html>
