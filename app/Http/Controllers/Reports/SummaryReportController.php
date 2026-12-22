<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\PeriodReportRequest;
use App\Services\Summary\SpaceSummary;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Resumen del responsable en PDF (sprint 7, PDF complejo): ocupación, ingresos e incidencias de cada
 * espacio, comparados con el periodo anterior. Mismos permisos que el informe de incidencias.
 */
class SummaryReportController extends ReportController
{
    public function create(): View
    {
        return $this->form(
            __('Resumen de espacios'),
            __('Ocupación, ingresos e incidencias de cada espacio, comparados con el periodo anterior, en PDF.'),
            'reports.summary.pdf',
        );
    }

    public function pdf(PeriodReportRequest $request): Response
    {
        $report = SpaceSummary::build($this->user(), $request->from(), $request->to(), $request->spaceId());

        return $this->download('pdf.summary', $report, $request, 'resumen');
    }
}
