<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('viajes', function (Blueprint $table) {
            $table->string('remissionNumber')->nullable()->unique();
            $table->date('invoicedAt')->nullable();
            $table->date('paidAt')->nullable();
            $table->foreignId('return_cargo_id')->nullable()->unique()->constrained('cargas')->restrictOnDelete();
            $table->date('returnedAt')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('viajes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('return_cargo_id');
            $table->dropUnique(['remissionNumber']);
            $table->dropColumn(['remissionNumber', 'invoicedAt', 'paidAt', 'returnedAt']);
        });
    }
};
