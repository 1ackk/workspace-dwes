<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('bookings.view-any');
    }

    public function view(User $user, Booking $booking): bool
    {
        if (! $user->can('bookings.view')) {
            return false;
        }

        return $this->hasFullAccess($user)
            || $this->isOwner($user, $booking)
            || $this->managesBooking($user, $booking);
    }

    public function create(User $user): bool
    {
        return $user->can('bookings.create');
    }

    /**
     * Quién puede confirmar (pagar) una reserva: solo su dueño, ni siquiera el administrador
     * paga por otro. Cuándo se puede lo decide BookingService::confirm.
     */
    public function confirm(User $user, Booking $booking): bool
    {
        return $user->can('bookings.confirm') && $this->isOwner($user, $booking);
    }

    /**
     * Quién puede cancelar. Cuándo se puede lo decide BookingService con el scope cancellable.
     */
    public function cancel(User $user, Booking $booking): bool
    {
        if (! $user->can('bookings.cancel')) {
            return false;
        }

        return $this->hasFullAccess($user) || $this->isOwner($user, $booking);
    }

    /**
     * Cambiar recursos u horario (sprint 7, CRUD de reservas): recepción y el administrador. El
     * dueño cancela y reserva de nuevo. Cuándo se puede lo decide BookingService::reschedule.
     */
    public function update(User $user, Booking $booking): bool
    {
        return $user->can('bookings.update') && $this->hasFullAccess($user);
    }

    /**
     * Quitar del listado (borrado lógico): solo el administrador. Qué reservas, BookingService::delete.
     */
    public function delete(User $user, Booking $booking): bool
    {
        return $user->can('bookings.delete');
    }

    /**
     * Los roles sin * en docs/permisos.md: no se limitan a lo suyo.
     */
    private function hasFullAccess(User $user): bool
    {
        return $user->hasAnyRole([RoleName::Admin, RoleName::Reception]);
    }

    private function isOwner(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id;
    }

    /**
     * La reserva incluye algún recurso de un espacio que este responsable gestiona.
     */
    private function managesBooking(User $user, Booking $booking): bool
    {
        return $user->hasRole(RoleName::SpaceManager)
            && $booking->resources()
                ->whereHas('space', fn ($query) => $query->where('manager_id', $user->id))
                ->exists();
    }
}
