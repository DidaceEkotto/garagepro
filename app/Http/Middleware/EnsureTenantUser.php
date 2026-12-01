<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\AppointmentReminderService;
use App\Services\HrAttendanceAlertService;
use App\Services\MaintenanceReminderService;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vérifie que la requête appartient bien à un sous-domaine tenant valide
 * et que l'utilisateur connecté appartient à ce tenant.
 */
class EnsureTenantUser
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->tenantContext->check()) {
            abort(404, 'Sous-domaine garage requis.');
        }

        $user = Auth::guard('web')->user();
        if (! $user || (int) $user->tenant_id !== (int) $this->tenantContext->id()) {
            return redirect()->route('tenant.login');
        }

        $tenant = $this->tenantContext->getTenant();
        if ($tenant && $tenant->status === Tenant::STATUS_SUSPENDED) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->route('tenant.login')->withErrors([
                'email' => 'Votre établissement a été suspendu ou banni par l\'administration. Aucune connexion n\'est possible.',
            ]);
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->route('tenant.login')->withErrors([
                'email' => 'Votre compte a été désactivé par le gérant de votre établissement. Veuillez le contacter.',
            ]);
        }

        if ($user->must_change_password
            && ! $request->is('mon-profil*')
            && ! $request->is('deconnexion')
            && ! $request->is('api/tenant/live-badges')) {
            return redirect()->route('tenant.profile.index')->with(
                'warning',
                'Par mesure de sécurité, veuillez modifier votre mot de passe temporaire avant de continuer.'
            );
        }

        app()->terminating(function () {
            app(AppointmentReminderService::class)->triggerAutomaticCheck();
            app(MaintenanceReminderService::class)->triggerAutomaticCheck();
            app(HrAttendanceAlertService::class)->triggerAutomaticCheck();
        });

        return $next($request);
    }
}
