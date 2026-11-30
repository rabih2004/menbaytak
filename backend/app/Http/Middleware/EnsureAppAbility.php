<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tokens are issued per app (customer | kitchen | driver). A kitchen token can never
 * reach driver endpoints and vice versa.
 */
class EnsureAppAbility
{
    public function handle(Request $request, Closure $next, string ...$apps): Response
    {
        $user = $request->user();
        $allowed = $user && collect($apps)->contains(fn (string $app) => $user->tokenCan("app:{$app}"));

        abort_unless($allowed, 403, __('auth.wrong_app'));
        abort_unless($user->isActive(), 403, __('auth.account_suspended'));

        return $next($request);
    }
}
