<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cargas', function (Blueprint $table) {
            $table->decimal('weight', 14, 2)->nullable()->change();
            $table->date('departureDate')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('cargas')->whereNull('weight')->orWhereNull('departureDate')->exists()) {
            throw new RuntimeException('Completa los pesos y fechas de salida antes de revertir esta migración.');
        }
        Schema::table('cargas', function (Blueprint $table) {
            $table->decimal('weight', 14, 2)->nullable(false)->change();
            $table->date('departureDate')->nullable(false)->change();
        });
    }
};
