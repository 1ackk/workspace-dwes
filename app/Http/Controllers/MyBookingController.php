<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingNotConfirmableException;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Detalle y pago simulado de una reserva. El listado "Mis reservas" es el componente Livewire
 * App\Livewire\MyBookings.
 */
class MyBookingController extends Controller
{
    public function show(Booking $booking): View
    {
        Gate::authorize('view', $booking);

        $booking->load(['resources.space', 'invoice']);

        return view('my-bookings.show', ['booking' => $booking]);
    }

    /**
     * Pago simulado: confirma la reserva. Quién puede lo decide la ruta (can:confirm,booking);
     * si todavía se puede, BookingService::confirm.
     */
    public function confirm(Booking $booking, BookingService $bookings): RedirectResponse
    {
        try {
            $bookings->confirm($booking);
        } catch (BookingNotConfirmableException $exception) {
            return to_route('my-bookings.show', $booking)->with('error', $exception->getMessage());
        }

        return to_route('my-bookings.show', $booking)
            ->with('status', __('Pago recibido: tu reserva está confirmada. Te hemos enviado un correo con el resumen.'));
    }
}
