<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\PeriodReportRequest;
use App\Services\Incidents\IncidentReport;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Informe de incidencias por periodo en PDF (sprint 7, PDF complejo). La ruta exige reports.view y
 * poder ver incidencias (IncidentPolicy::viewAny): el responsable, las de sus espacios, y el
 * administrador, todas. El contable saca otros informes, pero no ve incidencias.
 */
class IncidentReportController extends ReportController
{
    public function create(): View
    {
        return $this->form(
            __('Informe de incidencias'),
            __('Incidencias abiertas en el periodo por estado, espacio y recurso, tiempo de resolución y lo que sigue pendiente, en PDF.'),
            'reports.incidents.pdf',
        );
    }

    public function pdf(PeriodReportRequest $request): Response
    {
        $report = IncidentReport::build($this->user(), $request->from(), $request->to(), $request->spaceId());

        return $this->download('pdf.incidents', $report, $request, 'incidencias');
    }
}
