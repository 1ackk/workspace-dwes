<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingNotConfirmableException;
use App\Models\Booking;
use App\Models\BookingResource;
use App\Services\Booking\BookingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Detalle, confirmación en PDF y pago simulado de una reserva. El listado "Mis reservas" es el componente Livewire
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
     * Confirmación de la reserva en PDF (sprint 7, PDF sencillo), para presentarla en recepción. La
     * misma autorización que el detalle; solo existe si está confirmada o ya se ha completado.
     */
    public function pdf(Booking $booking): Response|RedirectResponse
    {
        Gate::authorize('view', $booking);

        if (! $booking->hasConfirmation()) {
            return to_route('my-bookings.show', $booking)
                ->with('error', __('Solo las reservas confirmadas o completadas tienen confirmación en PDF.'));
        }

        // El dueño puede estar dado de baja: la reserva sigue siendo suya.
        $booking->load(['resources.space', 'user' => fn ($query) => $query->withTrashed()]);

        return Pdf::loadView('pdf.booking', [
            'booking' => $booking,
            // Manda la franja que antes deja de poder cancelarse, como en BookingService.
            'cancelBefore' => $booking->slots()->with('resource.space')->get()
                ->map(fn (BookingResource $slot) => $slot->start_at->copy()->subHours($slot->resource->space->cancellation_notice_hours))
                ->min(),
            'generatedAt' => now(),
        ])
            ->setPaper('a4')
            ->download("reserva-{$booking->id}.pdf");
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
