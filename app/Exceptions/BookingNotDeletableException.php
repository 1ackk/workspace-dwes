<?php

namespace App\Exceptions;

/**
 * La reserva no se puede quitar del listado (BookingService::delete).
 */
class BookingNotDeletableException extends BookingException
{
    public static function stillInUse(): self
    {
        return new self(__('Solo se borran las reservas canceladas o caducadas. Cancélala antes.'));
    }

    public static function invoiced(): self
    {
        return new self(__('La reserva está en una factura: no se puede borrar.'));
    }
}
