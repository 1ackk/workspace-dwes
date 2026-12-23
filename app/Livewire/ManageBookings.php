<?php

namespace App\Livewire;

use App\Enums\BookingStatus;
use App\Enums\RoleName;
use App\Exceptions\BookingException;
use App\Livewire\Concerns\WithCurrentUser;
use App\Livewire\Concerns\WithLiveLocale;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Pricing\InvalidSlotException;
use App\Services\Pricing\PriceCalculator;
use App\Services\Pricing\Slot;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Gestión de reservas (sprint 7, quinto CRUD Livewire): listar con filtros, crear en nombre de un
 * usuario, cambiar recursos y horario, cancelar y borrar. Es el único formulario con varias franjas,
 * así que aquí se ve entera la relación n:n entre reservas y recursos.
 *
 * El componente es fino: quién puede lo decide BookingPolicy en cada acción y cuándo se puede,
 * BookingService, que vuelve a comprobar las franjas bajo bloqueo y calcula el precio.
 * - Recepción y administrador: ven todas, crean, cambian y cancelan. Borrar, solo el administrador.
 * - Responsable: solo consulta las que incluyen algún recurso de sus espacios.
 */
#[Title('Gestión de reservas')]
class ManageBookings extends Component
{
    use WithCurrentUser, WithLiveLocale, WithPagination;

    public const PER_PAGE = 15;

    /** Franjas como mucho por reserva en este formulario. */
    public const MAX_LINES = 10;

    /** Una hora "H:i" en punto o y media: las reservas van en bloques de 30 minutos. */
    private const HALF_HOUR = '/^([01]\d|2[0-3]):(00|30)$/';

    private const EMPTY_LINE = ['resourceId' => '', 'day' => '', 'start' => '', 'end' => ''];

    /** Reserva que se está cambiando; null mientras se crea una. El cliente no la puede cambiar. */
    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $showForm = false;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $dayFilter = '';

    #[Url(except: '')]
    public string $statusFilter = '';

    /** Solo de hoy en adelante. Si se filtra por un día concreto no se tiene en cuenta. */
    #[Url(except: true)]
    public bool $upcoming = true;

    /** Solo al crear: de quién es la reserva. */
    public string $userId = '';

    /**
     * Una línea por franja. No se puede llamar $slots: Livewire ya usa ese nombre por dentro.
     *
     * @var array<int, array{resourceId: string, day: string, start: string, end: string}>
     */
    public array $lines = [self::EMPTY_LINE];

    public ?string $notice = null;

    public ?string $problem = null;

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'lines' => ['required', 'array', 'max:'.self::MAX_LINES],
            'lines.*.resourceId' => ['required', 'integer', Rule::exists('resources', 'id')->where('active', true)],
            'lines.*.day' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'lines.*.start' => ['required', 'regex:'.self::HALF_HOUR],
            'lines.*.end' => ['required', 'regex:'.self::HALF_HOUR],
        ];

        if ($this->editingId === null) {
            $rules['userId'] = ['required', 'integer', Rule::in(array_keys($this->userOptions()))];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        $messages = [
            'lines.required' => __('La reserva debe incluir al menos una franja.'),
            'lines.array' => __('Las franjas no son válidas.'),
            'lines.max' => __('Una reserva no puede tener más de :max franjas.'),
            'lines.*.resourceId.required' => __('Elige un recurso.'),
            'lines.*.resourceId.integer' => __('El recurso no es válido.'),
            'lines.*.resourceId.exists' => __('El recurso no existe o no está disponible.'),
            'lines.*.day.required' => __('Elige un día.'),
            'lines.*.day.date_format' => __('El día no es válido.'),
            'lines.*.day.after_or_equal' => __('No se puede reservar un día pasado.'),
            'lines.*.start.required' => __('Indica la hora de inicio.'),
            'lines.*.start.regex' => __('La hora debe ser en punto o y media (por ejemplo, 10:00 o 10:30).'),
            'lines.*.end.required' => __('Indica la hora de fin.'),
            'lines.*.end.regex' => __('La hora debe ser en punto o y media (por ejemplo, 10:00 o 10:30).'),
        ];

        return $this->editingId !== null ? $messages : [
            ...$messages,
            'userId.required' => __('Elige para quién es la reserva.'),
            'userId.integer' => __('El usuario no es válido.'),
            'userId.in' => __('Ese usuario no puede tener reservas.'),
        ];
    }

    /**
     * Validación en vivo al salir de cada campo; los filtros vuelven a la página 1.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'dayFilter', 'statusFilter', 'upcoming'], true)) {
            $this->resetPage();

            return;
        }

        $isLineField = preg_match('/^lines\.\d+\.(resourceId|day|start|end)$/', $property) === 1;

        if ($isLineField || ($property === 'userId' && $this->editingId === null)) {
            $this->validateOnly($property);
        }
    }

    public function create(): void
    {
        Gate::authorize('create', Booking::class);
        $this->authorizeManagement();

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $bookingId): void
    {
        $booking = $this->findBooking($bookingId);
        Gate::authorize('update', $booking);

        $this->resetForm();
        $this->editingId = $booking->id;
        $this->lines = $booking->slots()->orderBy('start_at')->orderBy('id')->get()
            ->map(fn ($slot) => [
                'resourceId' => (string) $slot->resource_id,
                'day' => $slot->start_at->format('Y-m-d'),
                'start' => $slot->start_at->format('H:i'),
                'end' => $slot->end_at->format('H:i'),
            ])
            ->values()
            ->all();
        $this->showForm = true;
    }

    /**
     * Añade una franja con el día y las horas de la última: lo normal es sumar otro recurso a la misma.
     */
    public function addLine(): void
    {
        if (count($this->lines) >= self::MAX_LINES) {
            return;
        }

        $last = end($this->lines);
        $this->lines[] = [...self::EMPTY_LINE, ...(is_array($last) ? $last : []), 'resourceId' => ''];
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) > 1) {
            unset($this->lines[$index]);
            $this->lines = array_values($this->lines);
            $this->resetErrorBag();
        }
    }

    public function save(BookingService $bookings): void
    {
        $this->notice = null;
        $this->problem = null;

        // Al cambiar se recarga y se autoriza otra vez: entre abrir y guardar pueden pasar cosas.
        $booking = $this->editingId === null ? null : $this->findBooking($this->editingId);

        if ($booking === null) {
            Gate::authorize('create', Booking::class);
            $this->authorizeManagement();
        } else {
            Gate::authorize('update', $booking);
        }

        $this->validate();

        try {
            if ($booking === null) {
                $owner = User::query()->findOrFail((int) $this->userId);
                $created = $bookings->createPending($owner, $this->selectedSlots() ?? []);
                $this->notice = __('Reserva creada para :name. Tiene hasta las :time para pagarla desde «Mis reservas».', [
                    'name' => $owner->name,
                    'time' => $created->expires_at?->format('H:i') ?? '—',
                ]);
            } else {
                $bookings->reschedule($booking, $this->selectedSlots() ?? []);
                $this->notice = __('Reserva actualizada. El usuario no recibe ningún correo por el cambio: avísale.');
            }
        } catch (BookingException $exception) {
            // El formulario se queda abierto con lo que había, para corregirlo.
            $this->problem = $exception->getMessage();

            return;
        }

        $this->closeForm();
    }

    public function cancel(int $bookingId, BookingService $bookings): void
    {
        $booking = $this->findBooking($bookingId);
        Gate::authorize('cancel', $booking);

        $this->attempt(
            fn () => $bookings->cancel($booking),
            __('Reserva cancelada. Se avisa al usuario por correo.'),
        );
    }

    public function delete(int $bookingId, BookingService $bookings): void
    {
        $booking = $this->findBooking($bookingId);
        Gate::authorize('delete', $booking);

        $this->attempt(fn () => $bookings->delete($booking), __('Reserva borrada.'));
    }

    public function closeForm(): void
    {
        $this->resetForm();
        $this->showForm = false;
        unset($this->bookings, $this->cancellableIds);
    }

    /**
     * @return LengthAwarePaginator<int, Booking>
     */
    #[Computed]
    public function bookings(): LengthAwarePaginator
    {
        $search = trim($this->search);
        $status = BookingStatus::tryFrom($this->statusFilter);
        $day = $this->isDate($this->dayFilter) ? $this->dayFilter : null;
        $onlyUpcoming = $day === null && $this->upcoming;

        return $this->visibleBookings()
            ->with(['resources.space', 'user' => fn ($query) => $query->withTrashed()])
            ->when($search !== '', fn (Builder $query) => $query->whereIn('user_id', User::withTrashed()
                ->where(fn (Builder $users) => $users->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%"))
                ->select('id')))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($day !== null, fn (Builder $query) => $query->whereDate('date', $day))
            ->when($onlyUpcoming, fn (Builder $query) => $query->upcoming())
            ->orderBy('date', $onlyUpcoming ? 'asc' : 'desc')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Cuáles de las reservas de la página se pueden cancelar todavía, con una sola consulta: decide si
     * se pintan los botones. El servicio lo vuelve a comprobar al pulsarlos.
     *
     * @return list<int>
     */
    #[Computed]
    public function cancellableIds(): array
    {
        $ids = collect($this->bookings()->items())->pluck('id');

        return array_values(Booking::query()->whereKey($ids)->cancellable()->pluck('id')->all());
    }

    /**
     * Precio orientativo de lo que hay en el formulario, con el mismo cálculo que usará el servicio.
     */
    #[Computed]
    public function price(): ?string
    {
        $slots = $this->showForm ? $this->selectedSlots() : null;

        if ($slots === null) {
            return null;
        }

        try {
            return app(PriceCalculator::class)->priceSlots($slots)->decimal();
        } catch (InvalidSlotException) {
            return null;
        }
    }

    public function render(): View
    {
        return view('livewire.manage-bookings', [
            'statuses' => collect(BookingStatus::cases())->mapWithKeys(fn (BookingStatus $status) => [$status->value => $status->label()])->all(),
            'resources' => $this->showForm ? Resource::activeOptions() : [],
            'users' => $this->showForm && $this->editingId === null ? $this->userOptions() : [],
            'canCreate' => $this->canManage(),
        ]);
    }

    /**
     * Ejecuta una acción del servicio y muestra su resultado o el motivo por el que no se puede.
     *
     * @param  callable(): mixed  $action
     */
    private function attempt(callable $action, string $done): void
    {
        $this->notice = null;
        $this->problem = null;

        try {
            $action();
            $this->notice = $done;
        } catch (BookingException $exception) {
            $this->problem = $exception->getMessage();
        }

        // Si estaba abierto el formulario de esta u otra reserva, sus datos pueden haber cambiado.
        $this->closeForm();
    }

    /**
     * Crear para otro es gestionar: bookings.create también lo tiene el usuario normal, que reserva
     * para sí mismo desde el calendario.
     */
    private function canManage(): bool
    {
        return $this->user()->can('bookings.update') && $this->user()->can('create', Booking::class);
    }

    private function authorizeManagement(): void
    {
        abort_unless($this->canManage(), 403);
    }

    /**
     * Las mismas reglas que BookingPolicy::view, como consulta: recepción y el administrador ven todas;
     * el responsable, las que incluyen algún recurso de sus espacios; cualquiera, las suyas.
     *
     * @return Builder<Booking>
     */
    private function visibleBookings(): Builder
    {
        $user = $this->user();
        Gate::authorize('viewAny', Booking::class);

        return Booking::query()->unless(
            $user->hasAnyRole([RoleName::Admin, RoleName::Reception]),
            fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('user_id', $user->id)
                ->orWhereHas('resources.space', fn (Builder $space) => $space->where('manager_id', $user->id))),
        );
    }

    private function findBooking(int $bookingId): Booking
    {
        return $this->visibleBookings()->findOrFail($bookingId);
    }

    /**
     * Usuarios activos que pueden tener reservas.
     *
     * @return array<int, string>
     */
    private function userOptions(): array
    {
        return User::permission('bookings.create')
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->mapWithKeys(fn (User $user) => [$user->id => "{$user->name} ({$user->email})"])
            ->all();
    }

    /**
     * Las líneas del formulario como franjas, o null si alguna está incompleta o mal escrita. Lo que
     * manda el navegador se comprueba antes de convertirlo, porque el precio se calcula sin validar.
     *
     * @return list<Slot>|null
     */
    private function selectedSlots(): ?array
    {
        $resources = Resource::query()->active()->whereKey(array_column($this->lines, 'resourceId'))->get()->keyBy('id');
        $slots = [];

        foreach ($this->lines as $line) {
            $resource = $resources->get((int) $line['resourceId']);
            $start = $this->moment($line['day'], $line['start']);
            $end = $this->moment($line['day'], $line['end']);

            if ($resource === null || $start === null || $end === null) {
                return null;
            }

            $slots[] = new Slot($resource, $start, $end);
        }

        return $slots;
    }

    private function moment(string $day, string $time): ?Carbon
    {
        return $this->isDate($day) && preg_match(self::HALF_HOUR, $time) === 1
            ? Carbon::createFromFormat('!Y-m-d H:i', "{$day} {$time}", config('app.timezone'))
            : null;
    }

    private function isDate(string $value): bool
    {
        return validator(['value' => $value], ['value' => ['required', 'date_format:Y-m-d']])->passes();
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'userId', 'lines');
        $this->resetErrorBag();
        unset($this->price);
    }
}
