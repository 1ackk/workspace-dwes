{{-- Estilos comunes de los informes de varias páginas. dompdf no procesa Tailwind: CSS sencillo. --}}
<style>
    @page { margin: 2.2cm 1.6cm 2cm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111827; }
    header { position: fixed; top: -1.5cm; left: 0; right: 0; font-size: 8pt; color: #6b7280; border-bottom: 1px solid #e5e7eb; }
    footer { position: fixed; bottom: -1.3cm; left: 0; right: 0; font-size: 8pt; color: #6b7280; }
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
