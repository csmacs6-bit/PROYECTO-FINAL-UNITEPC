<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Protrack
{
    private const BASE = 'https://api.protrack365.com';

    public function location(): array
    {
        $account = (string) config('services.protrack.account');
        $password = (string) config('services.protrack.password');
        $imei = (string) config('services.protrack.imei');
        if (!$account || !$password || !preg_match('/^\d{15}$/', $imei)) {
            throw new RuntimeException('Configura el usuario, contraseña e IMEI de Protrack en el backend.', 503);
        }
        // File cache avoids requiring database tables for the integration.
        $cache = Cache::store('file');
        $key = 'protrack.'.hash('sha256', $account.'|'.$password);
        return $cache->lock($key.'.lock', 60)->block(5, function () use ($cache, $key, $account, $password, $imei) {
            return $cache->remember($key.'.location.'.$imei, 15, function () use ($cache, $key, $account, $password, $imei) {
                $token = $cache->remember($key.'.token', 5400, function () use ($account, $password) {
                    $time = time();
                    $result = $this->request('/authorization', [
                        'time' => $time, 'account' => $account,
                        'signature' => md5(md5($password).$time),
                    ]);
                    $token = $result['record']['access_token'] ?? null;
                    if (!is_string($token) || !$token) {
                        throw new RuntimeException('Protrack no entregó un acceso válido. Revisa la cuenta y su permiso de API.', 502);
                    }
                    return $token;
                });
                try {
                    $result = $this->request('/track', ['access_token' => $token, 'imeis' => $imei]);
                } catch (RuntimeException $error) {
                    // The next refresh reauthorizes, without repeated login attempts in one request.
                    $cache->forget($key.'.token');
                    throw $error;
                }
                $row = collect($result['record'] ?? [])->first(fn ($item) => is_array($item) && (string) ($item['imei'] ?? '') === $imei);
                if (!$row) {
                    throw new RuntimeException('Protrack no devolvió este GPS. Comprueba que el IMEI pertenezca a tu cuenta.', 502);
                }
                $lat = $row['latitude'] ?? null;
                $lng = $row['longitude'] ?? null;
                $gpsTime = (int) ($row['gpstime'] ?? 0);
                $valid = is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180 && $gpsTime > 0 && !((float) $lat === 0.0 && (float) $lng === 0.0);
                return [
                    'label' => config('services.protrack.label'),
                    'imei' => $imei,
                    'latitude' => $valid ? (float) $lat : null,
                    'longitude' => $valid ? (float) $lng : null,
                    'gps_time' => $gpsTime > 0 ? gmdate('c', $gpsTime) : null,
                    'heartbeat_time' => !empty($row['hearttime']) ? gmdate('c', (int) $row['hearttime']) : null,
                    'speed' => is_numeric($row['speed'] ?? null) && $row['speed'] >= 0 ? (float) $row['speed'] : null,
                    'status' => [1 => 'Nunca conectado', 2 => 'Conectado', 3 => 'Servicio vencido', 4 => 'Desconectado', 5 => 'Bloqueado'][(int) ($row['datastatus'] ?? 0)] ?? 'Desconocido',
                    'engine' => [0 => 'Apagado', 1 => 'Encendido'][(int) ($row['accstatus'] ?? -1)] ?? 'Sin información',
                    'stale' => !$valid || time() - $gpsTime > 120 || $gpsTime > time() + 300,
                    'checked_at' => gmdate('c'),
                ];
            });
        });
    }

    private function request(string $path, array $query): array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(15)
                ->withoutRedirecting()->get(self::BASE.'/api'.$path, $query);
            $data = $response->json();
        } catch (\Throwable) {
            // Never expose upstream request URLs: they contain tokens and signatures.
            throw new RuntimeException('No se pudo conectar con Protrack. Revisa Internet e intenta nuevamente.', 502);
        }
        if (!$response->successful() || !is_array($data) || !isset($data['code']) || (int) $data['code'] !== 0) {
            $code = is_array($data) && is_numeric($data['code'] ?? null) ? (int) $data['code'] : null;
            $reason = match ($code) {
                20001 => 'Usuario o contraseña incorrectos para la API de Protrack.',
                10007 => 'Tu cuenta no tiene permiso para esta consulta API.',
                10013 => 'El IMEI no está autorizado para tu cuenta.',
                10014 => 'Protrack rechazó la hora de la solicitud. Revisa la fecha y hora de Windows.',
                10016 => 'La cuenta de Protrack está bloqueada.',
                10009 => 'Demasiadas consultas a Protrack. Espera antes de reintentar.',
                10002, 10003, 10010, 10011, 10012 => 'El acceso de Protrack venció o fue invalidado. Reintenta en unos segundos.',
                20005 => 'El dispositivo no existe en esta cuenta.',
                20017 => 'El dispositivo está desconectado.',
                20023 => 'Protrack no tiene datos disponibles del dispositivo.',
                20046 => 'El servicio del dispositivo está vencido.',
                20089 => 'El dispositivo está bloqueado.',
                default => 'Protrack no entregó una respuesta válida para esta consulta.',
            };
            $stage = $path === '/authorization' ? 'autenticación' : 'ubicación';
            $detail = $code !== null ? 'Código '.$code : 'HTTP '.$response->status();
            throw new RuntimeException($reason.' ('.$stage.'; '.$detail.').', 502);
        }
        return $data;
    }
}
