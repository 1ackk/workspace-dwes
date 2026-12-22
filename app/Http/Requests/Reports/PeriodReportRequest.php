<?php

namespace App\Http\Requests\Reports;

use App\Models\User;
use App\Services\Occupancy\OccupancyReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Periodo y espacio de los informes en PDF (ocupación, incidencias y resumen). El espacio, si se elige, tiene que ser uno de los que
 * el usuario puede consultar: un responsable no puede sacar el informe de un espacio ajeno.
 */
class PeriodReportRequest extends FormRequest
{
    /**
     * La ruta ya ha pasado por el middleware can:reports.view.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $spaceIds = $user instanceof User ? OccupancyReport::spacesFor($user)->pluck('id')->all() : [];

        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'space' => [
                'nullable',
                'integer',
                Rule::in($spaceIds),
            ],
        ];
    }

    /**
     * El periodo no puede pasar de MAX_DAYS días: el desglose diario tiene una fila por día.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['from', 'to'])) {
                    return;
                }

                $days = (int) $this->from()->diffInDays($this->to()) + 1;

                if ($days > OccupancyReport::MAX_DAYS) {
                    $validator->errors()->add('to', __('El periodo no puede pasar de :max días.', ['max' => OccupancyReport::MAX_DAYS]));
                }
            },
        ];
    }

    public function from(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('from')->toString());
    }

    public function to(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('to')->toString());
    }

    public function spaceId(): ?int
    {
        return $this->filled('space') ? $this->integer('space') : null;
    }

    /**
     * Con un periodo no válido vuelve al formulario de ese mismo informe, con los errores: la ruta
     * del PDF es la del formulario más ".pdf" (reports.occupancy → reports.occupancy.pdf).
     */
    protected function getRedirectUrl(): string
    {
        return route(Str::beforeLast((string) $this->route()?->getName(), '.pdf'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.required' => __('Indica el primer día del periodo.'),
            'from.date_format' => __('La fecha inicial no es válida.'),
            'to.required' => __('Indica el último día del periodo.'),
            'to.date_format' => __('La fecha final no es válida.'),
            'to.after_or_equal' => __('La fecha final no puede ser anterior a la inicial.'),
            'space.integer' => __('El espacio no es válido.'),
            'space.in' => __('No puedes consultar ese espacio.'),
        ];
    }
}
