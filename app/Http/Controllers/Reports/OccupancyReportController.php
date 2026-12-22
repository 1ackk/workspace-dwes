<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\PeriodReportRequest;
use App\Services\Occupancy\OccupancyReport;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Informe de ocupación por periodo en PDF (sprint 6, PDF complejo). Lo sacan el responsable, el
 * contable y el administrador (can:reports.view en la ruta).
 */
class OccupancyReportController extends ReportController
{
    public function create(): View
    {
        return $this->form(
            __('Informe de ocupación'),
            __('Horas reservadas frente a horas disponibles de cada recurso, por espacio y por día, en PDF.'),
            'reports.occupancy.pdf',
        );
    }

    public function pdf(PeriodReportRequest $request): Response
    {
        $report = OccupancyReport::build($this->user(), $request->from(), $request->to(), $request->spaceId());

        return $this->download('pdf.occupancy', $report, $request, 'ocupacion');
    }
}
