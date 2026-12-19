<?php

namespace App\Http\Middleware;

use App\Services\ApiTokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memeriksa token Bearer. Permintaan tanpa token yang sah dijawab 401. Izin per organisasi tetap diperiksa
 * oleh pengendali melalui AccessChecker.
 */
class AutentikasiTokenApi
{
    public function __construct(private ApiTokenService $token)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $bearer = (string) $request->bearerToken();
        $user = $bearer === '' ? null : $this->token->autentikasi($bearer);

        if ($user === null) {
            return response()->json(['pesan' => 'Token tidak valid atau sudah kedaluwarsa.'], 401);
        }

        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
