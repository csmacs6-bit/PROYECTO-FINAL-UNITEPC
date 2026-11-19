<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('combustible')->whereNotNull('initial_trip_id')->where('amount', '>', 0)
            ->where(fn ($query) => $query->whereNull('liters')->orWhereNull('price'))
            ->orderBy('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('combustible')->where('id', $row->id)->update([
                        'price' => 17.95,
                        'liters' => round((float) $row->amount / 17.95, 2),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Keep calculated quantities: removing them would discard recorded information.
    }
};
