<?php

use App\Enums\BookingStatus;
use App\Exceptions\BookingNotDeletableException;
use App\Exceptions\BookingNotEditableException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Resource;
use App\Models\Space;
use App\Services\Booking\BookingService;
use App\Services\Pricing\InvalidSlotException;
use App\Services\Pricing\Slot;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 09:00:00');

    $this->service = app(BookingService::class);
    $this->space = Space::factory()->create(['opens_at' => '08:00', 'closes_at' => '20:00', 'cancellation_notice_hours' => 24]);
    $this->room = Resource::factory()->for($this->space)->create();
    $this->desk = Resource::factory()->for($this->space)->create();
    $this->booking = Booking::factory()->confirmed()
        ->withSlot($this->room, Carbon::parse('2026-12-10 10:00'), Carbon::parse('2026-12-10 12:00'))
        ->create(['date' => '2026-12-10']);
});

function newSlotAt(Resource $resource, string $start, string $end): Slot
{
    return new Slot($resource, Carbon::parse($start), Carbon::parse($end));
}

describe('reschedule', function () {
    test('replaces the slots, the date and the price, and keeps the status', function () {
        $changed = $this->service->reschedule($this->booking, [
            newSlotAt($this->desk, '2026-12-12 16:00', '2026-12-12 17:00'),
            newSlotAt($this->room, '2026-12-11 09:00', '2026-12-11 10:00'),
        ]);

        $fresh = $this->booking->fresh();
        $sum = $fresh->slots->sum(fn ($slot) => (float) $slot->precio_final);

        expect($changed->id)->toBe($this->booking->id)
            ->and($fresh->status)->toBe(BookingStatus::Confirmed)
            ->and($fresh->date->toDateString())->toBe('2026-12-11')
            ->and($fresh->slots->pluck('resource_id')->sort()->values()->all())->toBe([$this->room->id, $this->desk->id])
            ->and((float) $fresh->total)->toEqualWithDelta($sum, 0.001)
            ->and((float) $fresh->total)->toBeGreaterThan(0);
    });

    test('a booking does not clash with itself', function () {
        $this->service->reschedule($this->booking, [newSlotAt($this->room, '2026-12-10 11:00', '2026-12-10 13:00')]);

        expect($this->booking->slots()->sole()->start_at->format('H:i'))->toBe('11:00');
    });

    test('nothing changes when another booking holds one of the slots', function () {
        Booking::factory()->confirmed()
            ->withSlot($this->desk, Carbon::parse('2026-12-12 16:00'), Carbon::parse('2026-12-12 17:00'))
            ->create();

        expect(fn () => $this->service->reschedule($this->booking, [
            newSlotAt($this->room, '2026-12-11 09:00', '2026-12-11 10:00'),
            newSlotAt($this->desk, '2026-12-12 16:30', '2026-12-12 17:30'),
        ]))->toThrow(SlotUnavailableException::class);

        expect($this->booking->fresh()->date->toDateString())->toBe('2026-12-10')
            ->and($this->booking->slots()->sole()->start_at->toDateTimeString())->toBe('2026-12-10 10:00:00');
    });

    test('the new slots follow the same rules as a new booking', function (string $start, string $end) {
        expect(fn () => $this->service->reschedule($this->booking, [newSlotAt($this->room, $start, $end)]))
            ->toThrow(InvalidSlotException::class);
    })->with([
        'fuera del horario' => ['2026-12-11 06:00', '2026-12-11 07:00'],
        'en el pasado' => ['2026-11-30 10:00', '2026-11-30 11:00'],
        'fin antes del inicio' => ['2026-12-11 12:00', '2026-12-11 11:00'],
    ]);

    test('the reminder is sent again for the new date', function () {
        $this->booking->forceFill(['reminder_sent_at' => now(), 'reminder_delivered_at' => now(), 'reminder_attempts' => 2])->save();

        $this->service->reschedule($this->booking, [newSlotAt($this->room, '2026-12-15 10:00', '2026-12-15 11:00')]);

        expect($this->booking->fresh())
            ->reminder_sent_at->toBeNull()
            ->reminder_delivered_at->toBeNull()
            ->reminder_attempts->toBe(0);
    });

    test('a pending booking keeps its hold', function () {
        $this->booking->update(['status' => BookingStatus::PendingPayment, 'expires_at' => now()->addMinutes(7)]);

        $this->service->reschedule($this->booking, [newSlotAt($this->room, '2026-12-15 10:00', '2026-12-15 11:00')]);

        expect($this->booking->fresh())
            ->status->toBe(BookingStatus::PendingPayment)
            ->expires_at->toDateTimeString()->toBe('2026-12-01 09:07:00');
    });

    test('it cannot be changed when it could not be cancelled', function (array $attributes, string $now, string $reason) {
        $this->booking->update($attributes);
        Carbon::setTestNow($now);

        expect(fn () => $this->service->reschedule($this->booking, [newSlotAt($this->room, '2026-12-20 10:00', '2026-12-20 11:00')]))
            ->toThrow(BookingNotEditableException::class, $reason);
    })->with([
        'cancelada' => [['status' => BookingStatus::Cancelled], '2026-12-01 09:00', 'La reserva ya está cancelada.'],
        'completada' => [['status' => BookingStatus::Completed], '2026-12-01 09:00', 'La reserva ya está completada.'],
        'sin antelación' => [[], '2026-12-09 11:00', 'Solo se puede cancelar con 24 horas de antelación'],
    ]);

    test('an invoiced booking cannot be changed', function () {
        $this->booking->forceFill(['invoice_id' => Invoice::factory()->create()->id])->save();

        expect(fn () => $this->service->reschedule($this->booking, [newSlotAt($this->room, '2026-12-20 10:00', '2026-12-20 11:00')]))
            ->toThrow(BookingNotEditableException::class, 'La reserva ya está facturada');
    });
});

describe('delete', function () {
    test('removes a cancelled or expired booking from the lists', function (BookingStatus $status) {
        $this->booking->update(['status' => $status]);

        $this->service->delete($this->booking);

        $this->assertSoftDeleted($this->booking);
    })->with([BookingStatus::Cancelled, BookingStatus::Expired]);

    test('keeps the rest', function (BookingStatus $status) {
        $this->booking->update(['status' => $status]);

        expect(fn () => $this->service->delete($this->booking))->toThrow(BookingNotDeletableException::class);
        $this->assertNotSoftDeleted($this->booking);
    })->with([BookingStatus::PendingPayment, BookingStatus::Confirmed, BookingStatus::Completed]);

    test('an invoiced booking is part of its invoice', function () {
        $this->booking->forceFill(['status' => BookingStatus::Cancelled, 'invoice_id' => Invoice::factory()->create()->id])->save();

        expect(fn () => $this->service->delete($this->booking))->toThrow(BookingNotDeletableException::class, 'está en una factura');
    });
});
