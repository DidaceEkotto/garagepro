<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;

/**
 * Permet de tester l'ensemble de MboaCar en mode sandbox sans inscription.
 */
class DemoController extends Controller
{
    public function enter(Request $request): RedirectResponse
    {
        $tenant = Tenant::where('slug', Tenant::DEMO_SLUG)->first();
        $user = $tenant
            ? User::withoutTenantScope()
                ->where('tenant_id', $tenant->id)
                ->where('email', 'gerant-demo@garagepro.app')
                ->first()
            : null;

        if (! $tenant || ! $user) {
            Artisan::call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

            $tenant = Tenant::where('slug', Tenant::DEMO_SLUG)->firstOrFail();
            $user = User::withoutTenantScope()
                ->where('tenant_id', $tenant->id)
                ->where('email', 'gerant-demo@garagepro.app')
                ->firstOrFail();
        }

        // Garantit que la sandbox démo reste strictement invisible sur le site public et SOS
        if ($tenant->b2b_directory_visible || $tenant->sos_enabled) {
            $tenant->update([
                'b2b_directory_visible' => false,
                'sos_enabled' => false,
            ]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('demo_tenant_id', $tenant->id);

        return redirect()->route('tenant.dashboard')
            ->with('success', 'Mode Sandbox Démo activé ! Explorez toutes les fonctionnalités librement.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $tenant = Tenant::where('slug', Tenant::DEMO_SLUG)->first();
        if ($tenant) {
            $tenant->forceDelete();
        }

        return $this->enter($request);
    }

    public function exitAndRedirect(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->forget(['demo_tenant_id', 'active_tenant_id', 'active_agency_id']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $target = $request->query('to', 'register');

        return match ($target) {
            'login', '/connexion' => redirect()->route('tenant.login'),
            'home', '/' => redirect()->route('home'),
            default => redirect()->route('register'),
        };
    }
}
