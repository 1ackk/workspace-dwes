<?php

namespace App\Exceptions;

/**
 * La reserva no admite cambios de recursos u horario (BookingService::reschedule).
 */
class BookingNotEditableException extends BookingException
{
    public static function invoiced(): self
    {
        return new self(__('La reserva ya está facturada: no se puede cambiar.'));
    }

    /**
     * Se cambia mientras se podría cancelar: el motivo es el mismo que daría la cancelación.
     */
    public static function because(BookingNotCancellableException $reason): self
    {
        return new self(__('La reserva ya no se puede cambiar. :reason', ['reason' => $reason->getMessage()]), previous: $reason);
    }
}
