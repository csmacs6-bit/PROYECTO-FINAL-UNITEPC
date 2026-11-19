<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('viajes', function (Blueprint $table) {
            $table->decimal('fuel', 14, 2)->default(0);
            $table->decimal('food', 14, 2)->default(0);
            $table->decimal('others', 14, 2)->default(0);
            $table->text('expenseNotes')->nullable();
        });
        Schema::table('combustible', function (Blueprint $table) {
            $table->foreignId('initial_trip_id')->nullable()->unique()->constrained('viajes')->cascadeOnDelete();
            $table->decimal('amount', 14, 2)->nullable();
            $table->decimal('liters', 14, 2)->nullable()->change();
            $table->decimal('price', 14, 2)->nullable()->change();
            $table->unsignedInteger('odometer')->nullable()->change();
            $table->string('location')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Entries containing only an amount cannot satisfy the original required columns.
        DB::table('combustible')->whereNotNull('initial_trip_id')->delete();
        Schema::table('combustible', function (Blueprint $table) {
            $table->dropConstrainedForeignId('initial_trip_id');
            $table->dropColumn('amount');
            $table->decimal('liters', 14, 2)->nullable(false)->change();
            $table->decimal('price', 14, 2)->nullable(false)->change();
            $table->unsignedInteger('odometer')->nullable(false)->change();
            $table->string('location')->nullable(false)->change();
        });
        Schema::table('viajes', fn (Blueprint $table) => $table->dropColumn(['fuel', 'food', 'others', 'expenseNotes']));
    }
};
