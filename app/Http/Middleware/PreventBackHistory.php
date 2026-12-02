<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class PreventBackHistory
{
    /**
     * Menambahkan header anti-cache dan mengaktifkan enkripsi history Inertia pada rute privat
     * agar tombol Back pasca-logout tidak dapat menampilkan data sebelumnya dari BFCache/SPA history.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Web Crypto (AES-GCM) pada Inertia v2 hanya aktif di secure context (HTTPS / localhost / 127.0.0.1).
        $shouldEncrypt = $request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true);
        if ($shouldEncrypt) {
            Inertia::encryptHistory();
        }

        try {
            $response = $next($request);
        } finally {
            if ($shouldEncrypt) {
                Inertia::encryptHistory((bool) config('inertia.history.encrypt', false));
            }
        }

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');

        return $response;
    }
}
