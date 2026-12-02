<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class TransportDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) throw new RuntimeException('Los datos de demostración solo se permiten en local o testing.');
        foreach (\App\Services\TransportBackup::TABLES as $table) {
            if (DB::table($table)->exists()) throw new RuntimeException('Usa una base vacía para la demostración. No se modificaron tus registros.');
        }
        $password = (string) env('DEMO_PASSWORD');
        if (strlen($password) < 8) throw new RuntimeException('Define DEMO_PASSWORD con al menos 8 caracteres antes de ejecutar el seeder.');
        DB::transaction(function () use ($password) {
            $stamp = ['created_at' => now(), 'updated_at' => now()];
            $truck = DB::table('camiones')->insertGetId([...$stamp, 'plate' => 'DEMO-001', 'brand' => 'Volvo', 'model' => 'FH', 'year' => 2020, 'vehicleType' => 'Tractocamión', 'capacity' => 30, 'status' => 'Disponible']);
            $driver = DB::table('conductores')->insertGetId([...$stamp, 'name' => 'Conductor de demostración', 'identity' => 'DEMO-CI-001', 'license' => 'DEMO-LIC-001', 'category' => 'C', 'expiresAt' => now()->addYears(2)->toDateString(), 'phone' => '70000000', 'truck_id' => $truck, 'status' => 'Activo']);
            foreach (['COBOCE R.L. (demostración)', 'Cliente de retorno (demostración)'] as $index => $name) {
                DB::table('clientes')->insert([...$stamp, 'name' => $name, 'nit' => 'DEMO-NIT-'.($index + 1), 'phone' => '70000000', 'email' => 'demo'.($index + 1).'@example.com', 'address' => 'Cochabamba', 'contact' => 'Contacto de demostración']);
            }
            foreach (['demo.admin' => 'Administrador', 'demo.chofer' => 'Chofer'] as $username => $role) {
                DB::table('usuarios')->insert([...$stamp, 'fullName' => $role.' de demostración', 'username' => $username, 'password' => Hash::make($password), 'role' => $role, 'status' => 'Activo', 'driver_id' => $role === 'Chofer' ? $driver : null]);
            }
        });
    }
}
