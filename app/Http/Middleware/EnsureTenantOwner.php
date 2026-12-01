<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve l'accès (ex: Abonnement) exclusivement au propriétaire principal du compte.
 */
class EnsureTenantOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user || ! $user->isAccountOwner()) {
            abort(403, 'Seul le propriétaire principal du compte a accès à cette section.');
        }

        return $next($request);
    }
}
