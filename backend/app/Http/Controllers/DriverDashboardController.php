<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class DriverDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->attributes->get('transportUser');
        abort_unless($user->role === 'Chofer', 403);
        $driver = $user->driver_id ? DB::table('conductores')->find($user->driver_id) : null;
        $trips = $driver ? DB::table('viajes')->where('driver_id', $driver->id)->orderByDesc('date')->orderByDesc('id')
            ->get(['id', 'description', 'origin', 'destination', 'date', 'arrivalDate', 'status']) : collect();
        $maintenance = $driver && $driver->truck_id ? DB::table('mantenimiento')->where('truck_id', $driver->truck_id)
            ->where('status', '!=', 'Realizado')->orderBy('date')->get(['id', 'description', 'date', 'workshop', 'status']) : collect();
        return response()->json(['linked' => (bool) $driver, 'trips' => $trips, 'maintenance' => $maintenance])->header('Cache-Control', 'no-store');
    }
}
