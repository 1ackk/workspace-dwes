<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\OccupancyReportRequest;
use App\Models\Space;
use App\Models\User;
use App\Services\Occupancy\OccupancyReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Informe de ocupación por periodo en PDF (sprint 6, PDF complejo). Quién puede sacarlo lo decide
 * la ruta (can:reports.view: responsable, contable y administrador); de qué espacios, el servicio
 * (OccupancyReport::spacesFor) y la validación del espacio elegido.
 */
class OccupancyReportController extends Controller
{
    /**
     * Formulario: periodo (por defecto, el mes pasado) y espacio.
     */
    public function create(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('reports.occupancy', [
            'spaces' => OccupancyReport::spacesFor($user)->orderBy('name')->pluck('name', 'id')->all(),
            'from' => today()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'to' => today()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            'maxDays' => OccupancyReport::MAX_DAYS,
        ]);
    }

    public function pdf(OccupancyReportRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $spaceId = $request->filled('space') ? $request->integer('space') : null;

        $report = OccupancyReport::build(
            $user,
            Carbon::parse($request->string('from')->toString()),
            Carbon::parse($request->string('to')->toString()),
            $spaceId,
        );

        return Pdf::loadView('pdf.occupancy', [
            'report' => $report,
            'space' => $spaceId === null ? null : Space::query()->find($spaceId)?->name,
            'user' => $user,
            'generatedAt' => now(),
        ])
            ->setPaper('a4')
            ->download('ocupacion-'.$report->from->format('Y-m-d').'-a-'.$report->to->format('Y-m-d').'.pdf');
    }
}
