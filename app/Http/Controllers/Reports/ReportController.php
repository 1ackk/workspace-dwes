<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\PeriodReportRequest;
use App\Models\Space;
use App\Models\User;
use App\Services\Occupancy\OccupancyReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Lo que comparten los informes por periodo en PDF: el formulario y la descarga. Quién puede sacarlos
 * lo decide la ruta; de qué espacios, OccupancyReport::spacesFor (en la consulta y en la validación).
 */
abstract class ReportController extends Controller
{
    /**
     * Formulario: periodo (por defecto, el mes pasado) y espacio.
     */
    protected function form(string $title, string $description, string $pdfRoute): View
    {
        return view('reports.period', [
            'title' => $title,
            'description' => $description,
            'pdfUrl' => route($pdfRoute),
            'spaces' => OccupancyReport::spacesFor($this->user())->orderBy('name')->pluck('name', 'id')->all(),
            'from' => today()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'to' => today()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            'maxDays' => OccupancyReport::MAX_DAYS,
        ]);
    }

    /**
     * $report es el objeto con los datos del informe; $name, el principio del nombre del archivo.
     */
    protected function download(string $view, object $report, PeriodReportRequest $request, string $name): Response
    {
        $pdf = Pdf::loadView($view, [
            'report' => $report,
            'space' => $request->spaceId() === null ? null : Space::query()->find($request->spaceId())?->name,
            'user' => $this->user(),
            'generatedAt' => now(),
        ])->setPaper('a4');
        $this->numberPages($pdf);

        return $pdf->download("{$name}-{$request->from()->toDateString()}-a-{$request->to()->toDateString()}.pdf");
    }

    /**
     * "Página 2 de 5" en el pie de cada página. El total solo se sabe con el documento ya montado, y
     * dompdf no lo da por CSS: hay que escribirlo en el lienzo después de render().
     */
    private function numberPages(DomPdf $pdf): void
    {
        $pdf->render();
        $dompdf = $pdf->getDomPDF();

        $dompdf->getCanvas()->page_text(
            480,
            808,
            __('Página :page de :total', ['page' => '{PAGE_NUM}', 'total' => '{PAGE_COUNT}']),
            $dompdf->getFontMetrics()->getFont('DejaVu Sans'),
            8,
            [0.42, 0.45, 0.5],
        );
    }

    protected function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
