<?php

namespace App\Livewire;

use App\Enums\BookingStatus;
use App\Exceptions\BookingNotCancellableException;
use App\Livewire\Concerns\WithCurrentUser;
use App\Livewire\Concerns\WithLiveLocale;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Mis reservas" (sprint 6): el listado de reservas del usuario con sesión, con
 * filtros que se aplican al momento (desde, hasta y estado) y paginación sin recargar la página.
 *
 * Sustituye a MyBookingController::index y a FilterMyBookingsRequest: las mismas reglas de
 * validación viven ahora en rules(). Los filtros van en la URL (#[Url]), así que un enlace con
 * ?from=… sigue funcionando y el botón "atrás" del navegador también.
 *
 * Los filtros los manda el cliente: se validan antes de usarlos y un filtro no válido no se aplica
 * (se muestra su error y el listado sigue con los demás). La consulta parte siempre de
 * auth()->user()->bookings(), así que nunca aparecen reservas de otro usuario.
 */
#[Title('Mis reservas')]
class MyBookings extends Component
{
    use WithCurrentUser, WithLiveLocale, WithPagination;

    public const PER_PAGE = 10;

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $status = '';

    public ?string $notice = null;

    public ?string $problem = null;

    /**
     * Al abrir la página con filtros en la URL se validan igual que si se hubieran escrito.
     */
    public function mount(): void
    {
        $this->validateFilters();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            // Sin "desde" no hay con qué comparar y after_or_equal fallaría.
            // Sin un "desde" válido no hay con qué comparar y after_or_equal daría un error engañoso.
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->isDate($this->from), 'after_or_equal:from')],
            'status' => ['nullable', Rule::in(array_column(BookingStatus::cases(), 'value'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'from.date_format' => __('La fecha inicial no es válida.'),
            'to.date_format' => __('La fecha final no es válida.'),
            'to.after_or_equal' => __('La fecha final no puede ser anterior a la inicial.'),
            'status.in' => __('El estado no es válido.'),
        ];
    }

    /**
     * Cualquier cambio de filtro vuelve a la página 1 (en la 3 de un filtro nuevo puede no haber
     * nada) y vuelve a validar todos los filtros, porque "hasta" depende de "desde".
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to', 'status'], true)) {
            $this->resetPage();
            $this->validateFilters();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('from', 'to', 'status');
        $this->resetErrorBag();
        $this->resetPage();
    }

    /**
     * El usuario cancela su reserva (CU-04). Quién puede lo decide BookingPolicy::cancel; si está a
     * tiempo, BookingService::cancel, que además avisa por correo.
     */
    public function cancelBooking(int $bookingId, BookingService $bookings): void
    {
        $booking = $this->user()->bookings()->findOrFail($bookingId);
        Gate::authorize('cancel', $booking);

        $this->notice = null;
        $this->problem = null;

        try {
            $bookings->cancel($booking);
            $this->notice = __('Reserva cancelada. Te hemos enviado un correo.');
        } catch (BookingNotCancellableException $exception) {
            $this->problem = $exception->getMessage();
        }

        unset($this->bookings, $this->cancellableIds);
    }

    /**
     * Reservas del usuario con sesión, con los filtros válidos, de la más reciente a la más antigua.
     *
     * @return LengthAwarePaginator<int, Booking>
     */
    #[Computed]
    public function bookings(): LengthAwarePaginator
    {
        $errors = $this->getErrorBag();

        return $this->user()->bookings()
            ->with('resources')
            ->when($this->from !== '' && ! $errors->has('from'), fn ($query) => $query->whereDate('date', '>=', $this->from))
            ->when($this->to !== '' && ! $errors->has('to'), fn ($query) => $query->whereDate('date', '<=', $this->to))
            ->when($this->status !== '' && ! $errors->has('status'), fn ($query) => $query->where('status', $this->status))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Cuáles de las reservas de la página se pueden cancelar todavía, con una sola consulta.
     *
     * @return list<int>
     */
    #[Computed]
    public function cancellableIds(): array
    {
        $ids = collect($this->bookings()->items())->pluck('id');

        return array_values($this->user()->bookings()->whereKey($ids)->cancellable()->pluck('id')->all());
    }

    public function hasFilters(): bool
    {
        return $this->from !== '' || $this->to !== '' || $this->status !== '';
    }

    public function render(): View
    {
        return view('livewire.my-bookings', [
            'statuses' => collect(BookingStatus::cases())
                ->mapWithKeys(fn (BookingStatus $status) => [$status->value => $status->label()])
                ->all(),
        ]);
    }

    /**
     * Valida los filtros sin lanzar la excepción de validación: los errores se quedan en la bolsa
     * de errores para pintarlos junto a su campo, y bookings() no aplica los filtros que fallan.
     */
    private function validateFilters(): void
    {
        $this->resetErrorBag();

        $validator = validator($this->only(['from', 'to', 'status']), $this->rules(), $this->messages());

        foreach ($validator->errors()->messages() as $filter => $messages) {
            $this->addError($filter, $messages[0]);
        }

        unset($this->bookings);
    }

    /**
     * Una fecha "Y-m-d" que existe (2026-02-31 no). El cliente puede mandar cualquier texto.
     */
    private function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
