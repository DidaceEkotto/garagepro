<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\RepairOrder;
use App\Models\RoadsideSosOffer;
use App\Models\RoadsideSosRequest;
use App\Models\Vehicle;
use App\Services\GreenApiService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tableau de bord SOS Dépannage côté Garage : réception des alertes GPS à proximité,
 * envoi d'offres (tarif + délai d'arrivée), suivi GPS en direct et conversion en OR.
 */
class RoadsideSosController extends Controller
{
    public function index(TenantContext $tenantContext): Response
    {
        return Inertia::render('Tenant/Sos/Index', $this->buildDashboardPayload($tenantContext));
    }

    /**
     * Flux JSON léger pour l'actualisation automatique en direct de /depannage-sos
     * (détecte immédiatement quand un conducteur valide une offre ou envoie un nouveau SOS).
     */
    public function feed(TenantContext $tenantContext): JsonResponse
    {
        return response()->json([
            'ok' => true,
            ...$this->buildDashboardPayload($tenantContext),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDashboardPayload(TenantContext $tenantContext): array
    {
        $tenant = $tenantContext->getTenant();
        $lat = $tenant->latitude;
        $lon = $tenant->longitude;
        $radius = max(10, (int) ($tenant->sos_radius_km ?: 35));

        $openRequests = RoadsideSosRequest::with(['offers' => fn ($q) => $q->where('tenant_id', $tenant->id)])
            ->where('status', RoadsideSosRequest::STATUS_OPEN)
            ->where('created_at', '>=', now()->subHours(24))
            ->latest('id')
            ->get()
            ->map(function (RoadsideSosRequest $r) use ($lat, $lon) {
                $dist = ($lat !== null && $lon !== null)
                    ? RoadsideSosRequest::haversineKm((float) $lat, (float) $lon, $r->latitude, $r->longitude)
                    : null;

                return [
                    'id' => $r->id,
                    'driver_name' => $r->driver_name,
                    'driver_phone' => $r->driver_phone,
                    'vehicle_info' => $r->vehicle_info,
                    'breakdown_type' => $r->breakdown_type,
                    'description' => $r->description,
                    'latitude' => $r->latitude,
                    'longitude' => $r->longitude,
                    'location_label' => $r->location_label,
                    'distance_km' => $dist,
                    'photo_urls' => $r->photoUrls(),
                    'created_at' => $r->created_at?->format('d/m H:i'),
                    'my_offer' => $r->offers->first(),
                ];
            })
            ->filter(fn (array $row) => $row['distance_km'] === null || $row['distance_km'] <= $radius)
            ->sortBy(fn (array $row) => $row['distance_km'] ?? 9999)
            ->values();

        $myMissions = RoadsideSosRequest::where('accepted_tenant_id', $tenant->id)
            ->latest('accepted_at')
            ->take(20)
            ->get()
            ->map(fn (RoadsideSosRequest $m) => [
                'id' => $m->id,
                'token' => $m->token,
                'driver_name' => $m->driver_name,
                'driver_phone' => $m->driver_phone,
                'vehicle_info' => $m->vehicle_info,
                'vehicle_plate' => $m->vehicle_plate,
                'breakdown_type' => $m->breakdown_type,
                'description' => $m->description,
                'latitude' => $m->latitude,
                'longitude' => $m->longitude,
                'responder_latitude' => $m->responder_latitude,
                'responder_longitude' => $m->responder_longitude,
                'responder_location_updated_at' => $m->responder_location_updated_at?->format('H:i:s'),
                'location_label' => $m->location_label,
                'photo_urls' => $m->photoUrls(),
                'status' => $m->status,
                'accepted_price' => $m->accepted_price,
                'accepted_eta_minutes' => $m->accepted_eta_minutes,
                'driver_rating' => $m->driver_rating,
                'driver_review_comment' => $m->driver_review_comment,
                'repair_order_id' => $m->repair_order_id,
                'accepted_at' => $m->accepted_at?->format('d/m H:i'),
            ])
            ->values();

        return [
            'openRequests' => $openRequests,
            'myMissions' => $myMissions,
            'tenantLocation' => [
                'latitude' => $lat,
                'longitude' => $lon,
                'formatted_location' => $tenant->formatted_location ?: $tenant->city,
                'sos_enabled' => (bool) $tenant->sos_enabled,
                'sos_radius_km' => $radius,
            ],
        ];
    }

    public function sendOffer(
        Request $request,
        RoadsideSosRequest $sosRequest,
        TenantContext $tenantContext,
        GreenApiService $greenApi
    ): RedirectResponse {
        if ($sosRequest->status !== RoadsideSosRequest::STATUS_OPEN) {
            return back()->with('error', 'Cette demande SOS a déjà été attribuée ou clôturée.');
        }

        $validated = $request->validate([
            'price' => ['required', 'integer', 'min:0', 'max:10000000'],
            'eta_minutes' => ['required', 'integer', 'min:5', 'max:360'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $tenant = $tenantContext->getTenant();
        $dist = ($tenant->latitude !== null && $tenant->longitude !== null)
            ? RoadsideSosRequest::haversineKm((float) $tenant->latitude, (float) $tenant->longitude, $sosRequest->latitude, $sosRequest->longitude)
            : null;

        RoadsideSosOffer::updateOrCreate(
            ['sos_request_id' => $sosRequest->id, 'tenant_id' => $tenant->id],
            [
                'user_id' => $request->user('web')->id,
                'price' => (int) $validated['price'],
                'eta_minutes' => (int) $validated['eta_minutes'],
                'distance_km' => $dist,
                'message' => $validated['message'] ?? null,
                'status' => RoadsideSosOffer::STATUS_PENDING,
            ]
        );

        try {
            $trackUrl = route('public.sos.track', ['token' => $sosRequest->token]);
            $greenApi->sendMessage(
                $sosRequest->driver_phone,
                "🛠️ *{$tenant->name}* propose d'intervenir pour votre panne !\nTarif estimé : *".number_format((int) $validated['price'], 0, ',', ' ')." FCFA* • Arrivée estimée : *{$validated['eta_minutes']} min*.\nValidez l'offre ici : {$trackUrl}"
            );
        } catch (\Throwable) {
            // non-blocking
        }

        return back()->with('success', 'Offre de dépannage envoyée au conducteur.');
    }

    public function updateMissionStatus(
        Request $request,
        RoadsideSosRequest $sosRequest,
        TenantContext $tenantContext,
        GreenApiService $greenApi
    ): RedirectResponse {
        $tenant = $tenantContext->getTenant();
        if ((int) $sosRequest->accepted_tenant_id !== (int) $tenant->id) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:on_the_way,resolved'],
        ]);

        $sosRequest->update([
            'status' => $validated['status'],
            'resolved_at' => $validated['status'] === 'resolved' ? now() : $sosRequest->resolved_at,
        ]);

        // Notification WhatsApp automatique au conducteur
        try {
            $trackUrl = route('public.sos.track', ['token' => $sosRequest->token]);
            if ($validated['status'] === RoadsideSosRequest::STATUS_ON_THE_WAY) {
                $greenApi->sendMessage(
                    $sosRequest->driver_phone,
                    "🚛 *{$tenant->name}* est en route vers votre position !\nSuivez son arrivée en direct : {$trackUrl}"
                );
            } elseif ($validated['status'] === RoadsideSosRequest::STATUS_RESOLVED) {
                $greenApi->sendMessage(
                    $sosRequest->driver_phone,
                    "✅ Votre dépannage avec *{$tenant->name}* est terminé !\nDonnez votre avis (1 à 5 étoiles) en 10 secondes : {$trackUrl}"
                );
            }
        } catch (\Throwable) {
            // non-blocking
        }

        return back()->with('success', 'Statut de la mission SOS mis à jour.');
    }

    /**
     * Partage GPS en temps réel du dépanneur (façon Uber) pour la carte du conducteur.
     */
    public function updateResponderLocation(
        Request $request,
        RoadsideSosRequest $sosRequest,
        TenantContext $tenantContext
    ): JsonResponse {
        if ((int) $sosRequest->accepted_tenant_id !== (int) $tenantContext->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $sosRequest->update([
            'responder_latitude' => (float) $validated['latitude'],
            'responder_longitude' => (float) $validated['longitude'],
            'responder_location_updated_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'updated_at' => $sosRequest->responder_location_updated_at?->format('H:i:s'),
        ]);
    }

    /**
     * Conversion en 1 clic d'une mission SOS en Client + Véhicule + Ordre de Réparation.
     */
    public function convertToRepairOrder(
        Request $request,
        RoadsideSosRequest $sosRequest,
        TenantContext $tenantContext
    ): RedirectResponse {
        $tenant = $tenantContext->getTenant();
        if ((int) $sosRequest->accepted_tenant_id !== (int) $tenant->id) {
            abort(403);
        }

        if ($sosRequest->repair_order_id) {
            return redirect()->route('tenant.repair_orders.index')
                ->with('info', 'Un Ordre de Réparation a déjà été créé pour cette mission SOS.');
        }

        $user = $request->user('web');
        $agencyId = $user->default_agency_id ?: Agency::where('tenant_id', $tenant->id)->value('id');

        $repairOrder = DB::transaction(function () use ($sosRequest, $tenant, $user, $agencyId) {
            $phone = trim((string) $sosRequest->driver_phone);

            $customer = Customer::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($phone) {
                    $q->where('phone', $phone)->orWhere('whatsapp_phone', $phone);
                })
                ->first();

            if (! $customer) {
                $customer = Customer::create([
                    'tenant_id' => $tenant->id,
                    'agency_id' => $agencyId,
                    'name' => $sosRequest->driver_name ?: 'Client SOS',
                    'phone' => $phone,
                    'whatsapp_phone' => $phone,
                    'notes' => 'Créé automatiquement depuis SOS Dépannage',
                ]);
            }

            $plate = strtoupper(trim((string) ($sosRequest->vehicle_plate ?: '')));
            $vehicle = null;
            if ($plate !== '') {
                $vehicle = Vehicle::where('tenant_id', $tenant->id)
                    ->where('license_plate', $plate)
                    ->first();
            }

            if (! $vehicle) {
                $vehicle = Vehicle::create([
                    'tenant_id' => $tenant->id,
                    'customer_id' => $customer->id,
                    'license_plate' => $plate !== '' ? $plate : 'SOS-'.strtoupper(Str::random(6)),
                    'brand' => $sosRequest->vehicle_brand ?: 'À préciser',
                    'model' => $sosRequest->vehicle_model ?: ($sosRequest->vehicle_info ?: 'Véhicule SOS'),
                ]);
            }

            $order = RepairOrder::create([
                'tenant_id' => $tenant->id,
                'agency_id' => $agencyId,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'order_number' => 'OR-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                'assigned_to' => $user->id,
                'status' => 'en_attente',
                'diagnostic_notes' => trim(
                    "Issu du SOS Dépannage ({$sosRequest->breakdown_type})"
                    .($sosRequest->location_label ? " — Lieu : {$sosRequest->location_label}" : '')
                    .($sosRequest->description ? "\n{$sosRequest->description}" : '')
                ),
            ]);

            $sosRequest->update(['repair_order_id' => $order->id]);

            return $order;
        });

        AuditLog::record(
            'sos.converted_to_repair_order',
            subject: $repairOrder,
            actor: $user,
            tenantId: $tenant->id,
            request: $request,
            metadata: ['sos_request_id' => $sosRequest->id, 'order_number' => $repairOrder->order_number]
        );

        return redirect()->route('tenant.repair_orders.index')
            ->with('success', "Ordre de réparation {$repairOrder->order_number} créé en 1 clic depuis la mission SOS !");
    }
}
