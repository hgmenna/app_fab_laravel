<?php

namespace App\Http\Controllers;

use App\Helpers\MobileAppIcons;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Sirve exclusivamente los recursos públicos de FAB Móvil y su manifiesto con la identidad visual configurada. */
class MobileAssetController extends Controller
{
    /**
     * Entrega un recurso permitido; el manifiesto conserva la identidad y adapta sólo los iconos de la variante activa.
     */
    public function __invoke(string $file): BinaryFileResponse|JsonResponse
    {
        $types = [
            'app.js' => 'text/javascript',
            'live-refresh.js' => 'text/javascript',
            'live-updates.js' => 'text/javascript',
            'ranking.js' => 'text/javascript',
            'registration.js' => 'text/javascript',
            'results.js' => 'text/javascript',
            'install.js' => 'text/javascript',
            'app.css' => 'text/css',
            'icons.svg' => 'image/svg+xml',
            'icon-192.png' => 'image/png',
            'icon-512.png' => 'image/png',
            'icon-navidad-2026-192.png' => 'image/png',
            'icon-navidad-2026-512.png' => 'image/png',
            'install-qr.png' => 'image/png',
            'manifest.webmanifest' => 'application/manifest+json',
        ];
        abort_unless(isset($types[$file]), 404);
        $path = base_path('public/fab-mobile/'.$file);
        abort_unless(is_file($path), 404);

        if ($file === 'manifest.webmanifest') {
            $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            $manifest['icons'] = MobileAppIcons::manifestIcons();

            return response()->json($manifest, 200, [
                'Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache', 'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->file($path, [
            'Content-Type' => $types[$file],
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
