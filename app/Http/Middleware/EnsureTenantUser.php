<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Services\AppointmentReminderService;
use App\Services\HrAttendanceAlertService;
use App\Services\MaintenanceReminderService;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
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
            // Évite une 404 au lancement d'une PWA déjà installée sur le domaine principal avec l'ancien start_url (/tableau-de-bord)
            if ($request->isMethod('GET') && $request->is('tableau-de-bord')) {
                $user = Auth::guard('web')->user();
                if ($user && $user->tenant_id) {
                    $userTenant = Tenant::find($user->tenant_id);
                    if ($userTenant && $userTenant->status !== Tenant::STATUS_SUSPENDED) {
                        $baseDomain = config('garagepro.tenant_base_domain', 'mboacar.com');
                        $scheme = $request->isSecure() || app()->isProduction() ? 'https' : 'http';

                        return redirect()->away("{$scheme}://{$userTenant->slug}.{$baseDomain}/tableau-de-bord");
                    }
                }

                return redirect()->route('home');
            }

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

        // Déconnexion automatique sans cron/job si aucune connexion/activité depuis plus de 14 jours
        if ($user->last_active_at && $user->last_active_at->lt(now()->subDays(14))) {
            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
            AuditLog::record(
                action: 'auth.session_expired_14d_inactivity',
                subject: $user,
                actor: $user,
                tenantId: $user->tenant_id,
                request: $request
            );
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->route('tenant.login')->withErrors([
                'email' => 'Votre session a expiré automatiquement après 14 jours sans connexion. Veuillez vous reconnecter.',
            ]);
        }

        if (! $user->last_active_at || $user->last_active_at->lt(now()->subMinutes(5))) {
            $user->forceFill(['last_active_at' => now()])->saveQuietly();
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

        // Contrôle granulaire par menu autorisé (cases à cocher dans /professionnels)
        if (! $user->isAccountOwner() && is_array($user->allowed_menus)) {
            $menuKey = \App\Services\TenantMenuCatalog::resolveMenuKeyForPath($request->path());
            if ($menuKey !== null && ! in_array($menuKey, $user->allowed_menus, true)) {
                abort(403, 'Accès refusé : ce menu n\'est pas autorisé pour votre compte.');
            }
        }

        app()->terminating(function () {
            app(AppointmentReminderService::class)->triggerAutomaticCheck();
            app(MaintenanceReminderService::class)->triggerAutomaticCheck();
            app(HrAttendanceAlertService::class)->triggerAutomaticCheck();
        });

        return $next($request);
    }
}
