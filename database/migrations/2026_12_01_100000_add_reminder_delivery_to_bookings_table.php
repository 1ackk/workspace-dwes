<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Estado de entrega del recordatorio de reserva próxima. reminder_sent_at sigue siendo "cuándo
     * se intentó por última vez"; con estas dos columnas se sabe si llegó a enviarse y cuántas veces
     * se ha intentado, para reenviarlo de forma controlada si el transporte de correo falló.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('reminder_delivered_at')->nullable()->after('reminder_sent_at');
            $table->unsignedTinyInteger('reminder_attempts')->default(0)->after('reminder_delivered_at');
        });

        // Las reservas ya recordadas antes de esta migración se dan por entregadas: no se sabe si
        // falló alguna, y reenviarlas todas sería peor que no hacerlo.
        DB::table('bookings')->whereNotNull('reminder_sent_at')->update([
            'reminder_delivered_at' => DB::raw('reminder_sent_at'),
            'reminder_attempts' => 1,
        ]);
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['reminder_delivered_at', 'reminder_attempts']);
        });
    }
};
