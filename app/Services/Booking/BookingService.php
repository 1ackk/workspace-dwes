<?php

namespace App\Services\Booking;

use App\Enums\BookingStatus;
use App\Events\BookingCancelled;
use App\Events\BookingConfirmed;
use App\Events\BookingExpired;
use App\Exceptions\BookingNotCancellableException;
use App\Exceptions\BookingNotConfirmableException;
use App\Exceptions\BookingNotDeletableException;
use App\Exceptions\BookingNotEditableException;
use App\Exceptions\InvalidBookingRequestException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Models\BookingResource;
use App\Models\Resource;
use App\Models\User;
use App\Services\Pricing\BookingPrice;
use App\Services\Pricing\InvalidSlotException;
use App\Services\Pricing\PriceCalculator;
use App\Services\Pricing\Slot;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class BookingService
{
    /** Las franjas empiezan y terminan en múltiplos de 30 minutos. */
    public const int BLOCK_MINUTES = 30;

    /**
     * Veces que DB::transaction repite la transacción si el motor la aborta por un
     * interbloqueo. El orden por id de lockResources ya lo evita; esto es la red de seguridad.
     */
    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(private PriceCalculator $calculator) {}

    /**
     * Crea una reserva pendiente de pago con todas las franjas, o no guarda nada.
     *
     * Antes de la transacción solo hay comprobaciones sin consultas. Es importante: en MySQL,
     * una lectura previa al bloqueo fijaría la foto de datos de la transacción y, tras esperar
     * el bloqueo, la comprobación de disponibilidad no vería la reserva del otro proceso.
     *
     * @param  list<Slot>  $slots
     */
    public function createPending(User $user, array $slots): Booking
    {
        $slots = array_map($this->inAppTimezone(...), $slots);
        $this->assertValidRequest($slots);

        return DB::transaction(fn () => $this->reserve($user, $slots), self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Cancela una reserva si el scope cancellable lo permite: es la única fuente de la regla.
     *
     * La fila se bloquea para serializar esta operación con otras sobre la misma reserva, y
     * el bloqueo es la primera consulta por el mismo motivo que en createPending.
     */
    public function cancel(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking): Booking {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! Booking::query()->whereKey($locked->id)->cancellable()->exists()) {
                throw $this->whyNotCancellable($locked);
            }

            $locked->update([
                'status' => BookingStatus::Cancelled,
                'cancelled_at' => now(),
            ]);

            // Solo se llega aquí si la cancelación se ha hecho. El evento espera al commit de esta
            // transacción: si algo la revierte, no se notifica nada.
            event(new BookingCancelled($locked));

            return $locked;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Cambia los recursos y el horario de una reserva: comprueba las franjas nuevas igual que al
     * crearla, recalcula el precio y sustituye las filas de la pivote, o no cambia nada.
     *
     * Se puede mientras se podría cancelar (scope cancellable) y no esté facturada: así, cambiarla de
     * día no sirve para saltarse la antelación mínima de cancelación. Mantiene su estado y, si está
     * pendiente, su retención.
     *
     * Orden de los bloqueos: primero la reserva y después los recursos por id. Las dos consultas que
     * bloquean van antes que ninguna otra por el mismo motivo que en createPending: en MySQL, una
     * lectura previa fijaría la foto de datos y no veríamos lo que otro proceso acaba de reservar.
     *
     * @param  list<Slot>  $slots
     */
    public function reschedule(Booking $booking, array $slots): Booking
    {
        $slots = array_map($this->inAppTimezone(...), $slots);
        $this->assertValidRequest($slots);

        return DB::transaction(function () use ($booking, $slots): Booking {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $slots = $this->lockSlots($slots);

            if ($locked->invoice_id !== null) {
                throw BookingNotEditableException::invoiced();
            }

            if (! Booking::query()->whereKey($locked->id)->cancellable()->exists()) {
                throw BookingNotEditableException::because($this->whyNotCancellable($locked));
            }

            foreach ($slots as $slot) {
                $this->assertAvailable($slot, $locked->id);
            }

            $price = $this->calculator->priceSlots($slots);

            // El recordatorio de la fecha anterior ya no sirve: se vuelve a enviar con la nueva.
            $locked->forceFill([
                'date' => $this->firstDay($slots),
                'total' => $price->decimal(),
                'reminder_sent_at' => null,
                'reminder_delivered_at' => null,
                'reminder_attempts' => 0,
            ])->save();

            $locked->slots()->delete();
            $this->attachSlots($locked, $price);

            return $locked->load('resources');
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Quita del listado una reserva cancelada o caducada (borrado lógico). Las demás ocupan una franja
     * o son historia, y una facturada forma parte de su factura.
     */
    public function delete(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->invoice_id !== null) {
                throw BookingNotDeletableException::invoiced();
            }

            if (! in_array($locked->status, [BookingStatus::Cancelled, BookingStatus::Expired], true)) {
                throw BookingNotDeletableException::stillInUse();
            }

            $locked->delete();
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Confirma una reserva pendiente de pago: es lo que ocurre cuando el pago ha ido bien.
     *
     * Hoy el pago es simulado y no crea filas en payments (esa tabla exige una factura). Una
     * pasarela real (A3) llamará a este mismo método cuando reciba la confirmación del cobro.
     *
     * Quién puede confirmar lo decide BookingPolicy::confirm; cuándo, este método. Solo se
     * confirma si la retención sigue vigente: una pendiente vencida ya no ocupa su franja y otro
     * usuario puede haberla reservado, aunque el comando de limpieza no haya corrido todavía.
     *
     * Un único UPDATE condicional, como en moveEach: si releaseUnpaid u otra confirmación cambian
     * la reserva a la vez, solo uno de los dos UPDATE encuentra la fila y el otro no la pisa.
     */
    public function confirm(Booking $booking): Booking
    {
        $now = now();

        $changed = Booking::query()
            ->whereKey($booking->id)
            ->where('status', BookingStatus::PendingPayment)
            ->where('expires_at', '>', $now)
            ->update(['status' => BookingStatus::Confirmed, 'expires_at' => null]);

        if ($changed === 0) {
            throw $this->whyNotConfirmable($booking);
        }

        $confirmed = Booking::query()->findOrFail($booking->id);

        // BookingConfirmed espera al commit si confirm se llama dentro de una transacción.
        event(new BookingConfirmed($confirmed));

        return $confirmed;
    }

    /**
     * Solo explica el motivo: la decisión ya la ha tomado el UPDATE condicional de confirm.
     */
    private function whyNotConfirmable(Booking $booking): BookingNotConfirmableException
    {
        $current = Booking::query()->find($booking->id);

        if ($current === null) {
            return BookingNotConfirmableException::notFound();
        }

        return match ($current->status) {
            BookingStatus::Confirmed => BookingNotConfirmableException::alreadyConfirmed(),
            BookingStatus::Cancelled => BookingNotConfirmableException::cancelled(),
            BookingStatus::Expired => BookingNotConfirmableException::expired(),
            BookingStatus::Completed => BookingNotConfirmableException::completed(),
            // Sigue pendiente, así que su retención ya venció (o no tenía): llegó tarde.
            BookingStatus::PendingPayment => BookingNotConfirmableException::holdExpired(),
        };
    }

    /**
     * Marca como caducadas las reservas pendientes cuya retención ya venció.
     * Devuelve cuántas han cambiado de verdad.
     *
     * Lanza BookingExpired solo por las reservas que su UPDATE cambió, no por las candidatas: una
     * que se confirmó entre la lectura y el UPDATE no se notifica. El aviso es secundario: el
     * cambio de estado ya está guardado, así que un fallo al notificar una reserva se registra y
     * no impide liberar ni avisar a las demás.
     */
    public function releaseUnpaid(CarbonInterface $now): int
    {
        $expiredIds = $this->moveEach(fn () => $this->unpaidAt($now), BookingStatus::Expired);

        foreach ($expiredIds as $id) {
            try {
                event(new BookingExpired(Booking::query()->findOrFail($id)));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return count($expiredIds);
    }

    public function countUnpaid(CarbonInterface $now): int
    {
        return $this->unpaidAt($now)->count();
    }

    /**
     * Marca como completadas las reservas confirmadas cuyas franjas ya terminaron todas.
     * Devuelve cuántas han cambiado de verdad.
     */
    public function completePast(CarbonInterface $now): int
    {
        return count($this->moveEach(fn () => $this->finishedAt($now), BookingStatus::Completed));
    }

    public function countPast(CarbonInterface $now): int
    {
        return $this->finishedAt($now)->count();
    }

    /**
     * @return Builder<Booking>
     */
    private function unpaidAt(CarbonInterface $now): Builder
    {
        return Booking::query()
            ->where('status', BookingStatus::PendingPayment)
            ->where('expires_at', '<', $now);
    }

    /**
     * @return Builder<Booking>
     */
    private function finishedAt(CarbonInterface $now): Builder
    {
        return Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->has('slots')
            ->whereDoesntHave('slots', fn (Builder $slots) => $slots->where('end_at', '>', $now));
    }

    /**
     * Cada UPDATE repite la regla completa: si la reserva cambió después de leer los ids
     * (por ejemplo, se confirmó el pago), la fila ya no cumple la condición y no se pisa.
     *
     * Devuelve los ids que el UPDATE cambió de verdad (las filas afectadas), no las candidatas.
     *
     * @param  Closure(): Builder<Booking>  $candidates
     * @return list<int>
     */
    private function moveEach(Closure $candidates, BookingStatus $status): array
    {
        $changed = [];

        foreach ($candidates()->pluck('id') as $id) {
            if ($candidates()->whereKey($id)->update(['status' => $status]) === 1) {
                $changed[] = (int) $id;
            }
        }

        return $changed;
    }

    /**
     * Solo explica el motivo: la decisión ya la ha tomado el scope cancellable.
     */
    private function whyNotCancellable(Booking $booking): BookingNotCancellableException
    {
        return match ($booking->status) {
            BookingStatus::Cancelled => BookingNotCancellableException::alreadyCancelled(),
            BookingStatus::Expired => BookingNotCancellableException::expired(),
            BookingStatus::Completed => BookingNotCancellableException::completed(),
            // Pendiente o confirmada: si ya no ocupa su franja es una pendiente cuya retención
            // venció (aunque el comando aún no la haya marcado); si la ocupa, llegó tarde.
            default => $this->stillHoldsItsSlots($booking)
                ? $this->pastDeadline($booking)
                : BookingNotCancellableException::expired(),
        };
    }

    /**
     * Si la reserva sigue ocupando su franja según la regla común Booking::blocking().
     */
    private function stillHoldsItsSlots(Booking $booking): bool
    {
        $query = Booking::query()->whereKey($booking->id);
        Booking::blocking($query);

        return $query->exists();
    }

    /**
     * El momento límite de la reserva es el de la franja que primero deja de poder cancelarse.
     */
    private function pastDeadline(Booking $booking): BookingNotCancellableException
    {
        $strictest = $booking->slots()->with('resource.space')->get()
            ->map(function (BookingResource $slot): array {
                $hours = $slot->resource->space->cancellation_notice_hours;

                return ['hours' => $hours, 'deadline' => $slot->start_at->copy()->subHours($hours)];
            })
            ->sortBy(fn (array $limit) => $limit['deadline']->getTimestamp())
            ->firstOrFail();

        return BookingNotCancellableException::pastDeadline($strictest['hours'], $strictest['deadline']);
    }

    private function inAppTimezone(Slot $slot): Slot
    {
        return new Slot(
            $slot->resource,
            $slot->start->copy()->setTimezone(config('app.timezone')),
            $slot->end->copy()->setTimezone(config('app.timezone')),
        );
    }

    /**
     * Comprobaciones que no necesitan la base de datos.
     *
     * @param  list<Slot>  $slots
     */
    private function assertValidRequest(array $slots): void
    {
        if ($slots === []) {
            throw InvalidBookingRequestException::noSlots();
        }

        $now = now();

        foreach ($slots as $slot) {
            $this->assertValidSlot($slot, $now);
        }

        $this->assertNoOverlapsBetween($slots);
    }

    private function assertValidSlot(Slot $slot, CarbonInterface $now): void
    {
        if ($slot->end->lessThanOrEqualTo($slot->start)) {
            throw InvalidSlotException::endNotAfterStart();
        }

        if (! $slot->start->isSameDay($slot->end)) {
            throw InvalidSlotException::crossesMidnight();
        }

        if (! $this->isOnGrid($slot->start) || ! $this->isOnGrid($slot->end)) {
            throw InvalidSlotException::offGrid();
        }

        if ($slot->start->lessThanOrEqualTo($now)) {
            throw InvalidSlotException::inThePast();
        }
    }

    private function isOnGrid(CarbonInterface $date): bool
    {
        return $date->minute % self::BLOCK_MINUTES === 0 && $date->format('s.u') === '00.000000';
    }

    /**
     * Estas franjas aún no están en la base de datos, así que se comparan en memoria:
     * ordenadas por inicio, basta con mirar cada una con la siguiente.
     *
     * @param  list<Slot>  $slots
     */
    private function assertNoOverlapsBetween(array $slots): void
    {
        foreach (collect($slots)->groupBy(fn (Slot $slot) => $slot->resource->id) as $resourceSlots) {
            $sorted = $resourceSlots->sortBy(fn (Slot $slot) => $slot->start->getTimestamp())->values();

            foreach ($sorted->sliding(2) as $pair) {
                if ($pair->first()->end->greaterThan($pair->last()->start)) {
                    throw InvalidBookingRequestException::overlappingSlots($pair->first()->resource);
                }
            }
        }
    }

    /**
     * El cuerpo de la transacción, en este orden: bloquear los recursos, volver a validarlos
     * con los datos bloqueados, comprobar la disponibilidad de cada franja, calcular el precio
     * y guardar la reserva con su pivote. Cualquier excepción deshace todo.
     *
     * @param  list<Slot>  $slots
     */
    private function reserve(User $user, array $slots): Booking
    {
        $slots = $this->lockSlots($slots);

        foreach ($slots as $slot) {
            $this->assertAvailable($slot);
        }

        $price = $this->calculator->priceSlots($slots);

        $booking = Booking::create([
            'user_id' => $user->id,
            'date' => $this->firstDay($slots),
            'status' => BookingStatus::PendingPayment,
            'expires_at' => now()->addMinutes(config()->integer('booking.hold_minutes')),
            'total' => $price->decimal(),
        ]);

        $this->attachSlots($booking, $price);

        return $booking->load('resources');
    }

    /**
     * La fecha de la reserva es el día de su primera franja.
     *
     * @param  list<Slot>  $slots
     */
    private function firstDay(array $slots): string
    {
        return collect($slots)->min(fn (Slot $slot) => $slot->start->toDateString());
    }

    private function attachSlots(Booking $booking, BookingPrice $price): void
    {
        foreach ($price->slots as $slotPrice) {
            $booking->resources()->attach($slotPrice->slot->resource->id, [
                'start_at' => $slotPrice->slot->start,
                'end_at' => $slotPrice->slot->end,
                'precio_final' => $slotPrice->decimal(),
            ]);
        }
    }

    /**
     * Bloquea los recursos y devuelve las franjas con el recurso recién leído y ya validado.
     *
     * @param  list<Slot>  $slots
     * @return list<Slot>
     */
    private function lockSlots(array $slots): array
    {
        $resources = $this->lockResources($slots);

        return array_map(fn (Slot $slot) => $this->withLockedResource($slot, $resources), $slots);
    }

    /**
     * Bloquea todos los recursos en una sola consulta y siempre en orden ascendente de id.
     * Si dos reservas comparten recursos, la segunda espera a que termine la primera; lo que
     * evita el orden fijo es el interbloqueo, en el que cada una esperaría a la otra en círculo.
     *
     * @param  list<Slot>  $slots
     * @return Collection<int, \App\Models\Resource>
     */
    private function lockResources(array $slots): Collection
    {
        $ids = array_unique(array_map(fn (Slot $slot) => $slot->resource->id, $slots));

        return Resource::query()
            ->with('space')
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * Comprueba el recurso con los datos recién bloqueados, y no con el modelo recibido.
     *
     * @param  Collection<int, \App\Models\Resource>  $resources
     */
    private function withLockedResource(Slot $slot, Collection $resources): Slot
    {
        $resource = $resources->get($slot->resource->id);

        if ($resource === null || ! $resource->active) {
            throw InvalidBookingRequestException::inactiveResource($slot->resource);
        }

        if (! $this->isWithinOpeningHours($slot, $resource)) {
            throw InvalidSlotException::outsideOpeningHours($resource);
        }

        return new Slot($resource, $slot->start, $slot->end);
    }

    private function isWithinOpeningHours(Slot $slot, Resource $resource): bool
    {
        return $slot->start->format('H:i') >= substr($resource->space->opens_at, 0, 5)
            && $slot->end->format('H:i') <= substr($resource->space->closes_at, 0, 5);
    }

    /**
     * $ignoreBookingId es la reserva que se está cambiando: no choca consigo misma.
     */
    private function assertAvailable(Slot $slot, ?int $ignoreBookingId = null): void
    {
        $isAvailable = Resource::query()
            ->whereKey($slot->resource->id)
            ->available($slot->start, $slot->end, $ignoreBookingId)
            ->exists();

        if (! $isAvailable) {
            throw new SlotUnavailableException($slot);
        }
    }
}
