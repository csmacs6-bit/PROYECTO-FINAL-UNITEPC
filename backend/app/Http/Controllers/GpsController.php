<?php

namespace App\Http\Controllers;

use App\Services\Protrack;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class GpsController extends Controller
{
    public function __invoke(Protrack $protrack): JsonResponse
    {
        $shareUrl = trim((string) config('services.protrack.share_url'));
        if ($shareUrl !== '') {
            $parts = parse_url($shareUrl);
            if (!$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'www.protrack365.com'
                || ($parts['path'] ?? '') !== '/page/share.jsp' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
                return response()->json(['message' => 'Enlace compartido de Protrack no válido. Revisa la configuración.', 'errors' => (object) []], 503)->header('Cache-Control', 'no-store');
            }
            return response()->json(['data' => null, 'share_url' => $shareUrl])->header('Cache-Control', 'no-store');
        }
        try {
            return response()->json(['data' => $protrack->location()])->header('Cache-Control', 'no-store');
        } catch (RuntimeException $error) {
            return response()->json(['message' => $error->getMessage(), 'errors' => (object) []], in_array($error->getCode(), [502, 503]) ? $error->getCode() : 503)->header('Cache-Control', 'no-store');
        } catch (\Throwable) {
            return response()->json(['message' => 'GPS temporalmente no disponible. Intenta nuevamente.', 'errors' => (object) []], 503)->header('Cache-Control', 'no-store');
        }
    }
}
