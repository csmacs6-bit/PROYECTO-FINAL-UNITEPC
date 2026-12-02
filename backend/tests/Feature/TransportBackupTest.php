<?php

namespace Tests\Feature;

use App\Services\TransportBackup;
use Database\Seeders\TransportDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TransportBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_encrypted_backup_recovers_relations_and_rejects_existing_data(): void
    {
        putenv('DEMO_PASSWORD=backup-test-only');
        try { $this->seed(TransportDemoSeeder::class); }
        finally { putenv('DEMO_PASSWORD'); }
        $token = $this->postJson('/api/login', ['username' => 'demo.admin', 'password' => 'backup-test-only'])->assertOk()->json('token');
        $tripId = $this->withToken($token)->postJson('/api/viajes', [
            'description' => 'Carga para respaldo', 'client_id' => DB::table('clientes')->value('id'),
            'truck_id' => DB::table('camiones')->value('id'), 'driver_id' => DB::table('conductores')->value('id'),
            'origin' => 'Cochabamba', 'destination' => 'La Paz', 'date' => now()->toDateString(),
            'freight' => 5000, 'fuel' => 1000, 'food' => 300, 'status' => 'Programado',
        ])->assertCreated()->json('data.id');
        $tripBefore = (array) DB::table('viajes')->find($tripId);
        $service = app(TransportBackup::class);
        $directory = sys_get_temp_dir().'/transport-backup-test-'.bin2hex(random_bytes(8));
        $file = $service->create($directory);
        try {
            $this->assertStringNotContainsString('demo.admin', file_get_contents($file));
            $before = DB::table('usuarios')->get()->toJson();
            try {
                $service->restore($file);
                $this->fail('Restore must reject an occupied database.');
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString('sin registros', $error->getMessage());
            }
            $this->assertSame($before, DB::table('usuarios')->get()->toJson());
            DB::table('access_tokens')->delete();
            foreach (array_reverse(TransportBackup::TABLES) as $table) DB::table($table)->delete();
            $counts = $service->restore($file);
            $this->assertSame(2, $counts['usuarios']);
            $this->assertSame(2, $counts['clientes']);
            $this->assertSame(1, $counts['conductores']);
            $this->assertSame(1, $counts['viajes']);
            $this->assertSame(1, $counts['combustible']);
            $this->assertSame($tripBefore, (array) DB::table('viajes')->find($tripId));
            $this->assertDatabaseHas('combustible', ['trip_id' => $tripId, 'amount' => 1000]);
            $this->assertDatabaseCount('access_tokens', 0);
            $this->assertSame($before, DB::table('usuarios')->get()->toJson());
            $this->assertSame(DB::table('conductores')->value('id'), DB::table('usuarios')->where('role', 'Chofer')->value('driver_id'));
            file_put_contents($file, 'invalid-backup');
            $this->expectException(\Illuminate\Contracts\Encryption\DecryptException::class);
            $service->restore($file);
        } finally {
            unlink($file);
            rmdir($directory);
        }
    }

    public function test_demo_data_does_not_overwrite_existing_records(): void
    {
        putenv('DEMO_PASSWORD=demo-test-only');
        try {
            $this->seed(TransportDemoSeeder::class);
            $this->expectException(\RuntimeException::class);
            $this->seed(TransportDemoSeeder::class);
        } finally { putenv('DEMO_PASSWORD'); }
    }
}
