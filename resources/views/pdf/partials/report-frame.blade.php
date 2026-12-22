{{-- Cabecera y pie que se repiten en cada página. Espera $title, $report (from, to), $generatedAt y $user.
     Sin "float": en dompdf, uno en un elemento fijo descoloca el contenido de todas las páginas. El
     número de página lo escribe ReportController, porque dompdf no conoce counter(pages). --}}
<header>
    {{ config('app.name') }} · {{ $title }} · {{ $report->from->format('d/m/Y') }} – {{ $report->to->format('d/m/Y') }}
</header>
<footer>
    {{ __('Generado el :date por :name', ['date' => $generatedAt->format('d/m/Y H:i'), 'name' => $user->name]) }}
</footer>
