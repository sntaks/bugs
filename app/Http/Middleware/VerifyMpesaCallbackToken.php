<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyMpesaCallbackToken
{
    /**
     * Accept an M-Pesa callback only when its URL carries the configured secret token.
     * A wrong or unset token answers 404, so the callback paths are not discoverable.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = (string) config('mpesa.callback_token');
        $providedToken = (string) $request->route('token');

        if ($expectedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
