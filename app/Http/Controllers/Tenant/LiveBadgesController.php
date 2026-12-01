<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentLink;
use App\Models\B2bMessage;
use App\Models\MarketplaceOrderItem;
use App\Models\PlatformMessage;
use App\Models\RepairOrder;
use App\Models\RoadsideSosRequest;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Endpoint ultra-léger interrogé discrètement toutes les 10s par la sidebar professionnelle
 * pour rafraîchir les badges de notification sans bloquer ni recharger la navigation.
 */
class LiveBadgesController extends Controller
{
    public function __invoke(TenantContext $tenantContext): JsonResponse
    {
        $tenant = $tenantContext->getTenant();
        if (! $tenant) {
            return response()->json(['ok' => false], 403);
        }

        $tenantId = $tenant->id;

        // 1. Messagerie & Notifications non lues
        $unreadMessages = PlatformMessage::where('tenant_id', $tenantId)
            ->where('recipient_type', PlatformMessage::TYPE_TENANT)
            ->where('is_read', false)
            ->count();

        // 2. Rendez-vous en attente (RDV en ligne + liens soumis)
        $pendingAppointments = Appointment::where('tenant_id', $tenantId)
            ->where('status', Appointment::STATUS_PENDING)
            ->count();

        if (Schema::hasTable('appointment_links')) {
            $pendingAppointments += AppointmentLink::where('tenant_id', $tenantId)
                ->where('status', AppointmentLink::STATUS_SUBMITTED)
                ->count();
        }

        // 3. Alertes SOS Dépannage ouvertes à proximité + missions acceptées en cours
        $sosCount = 0;
        if (Schema::hasTable('roadside_sos_requests')) {
            $lat = $tenant->latitude;
            $lon = $tenant->longitude;
            $radius = max(10, (int) ($tenant->sos_radius_km ?: 35));

            $openSos = RoadsideSosRequest::where('status', RoadsideSosRequest::STATUS_OPEN)
                ->where('created_at', '>=', now()->subHours(24))
                ->get(['id', 'latitude', 'longitude']);

            foreach ($openSos as $r) {
                if ($lat === null || $lon === null) {
                    $sosCount++;
                } else {
                    $dist = RoadsideSosRequest::haversineKm((float) $lat, (float) $lon, (float) $r->latitude, (float) $r->longitude);
                    if ($dist <= $radius) {
                        $sosCount++;
                    }
                }
            }

            $sosCount += RoadsideSosRequest::where('accepted_tenant_id', $tenantId)
                ->whereIn('status', [RoadsideSosRequest::STATUS_ACCEPTED, RoadsideSosRequest::STATUS_ON_THE_WAY])
                ->count();
        }

        // 4. Commandes Marketplace en attente (lignes de commande du vendeur non traitées)
        $pendingOrders = 0;
        if (Schema::hasTable('marketplace_order_items')) {
            $pendingOrders = MarketplaceOrderItem::where('tenant_id', $tenantId)
                ->where(function ($q) {
                    $q->where('is_seen_by_seller', false)
                        ->orWhereIn('seller_status', ['nouveau', 'en_attente', 'pending']);
                })
                ->count();
        }

        // 5. Messages Réseau Pro B2B non lus
        $unreadB2b = 0;
        if (Schema::hasTable('b2b_messages')) {
            $unreadB2b = B2bMessage::whereHas('conversation', function ($q) use ($tenantId) {
                $q->where('tenant_one_id', $tenantId)->orWhere('tenant_two_id', $tenantId);
            })
                ->where('sender_tenant_id', '!=', $tenantId)
                ->whereNull('read_at')
                ->count();
        }

        // 6. Alertes d'affectation sur pont / OR pour le professionnel connecté
        $myBayAlerts = 0;
        $user = Auth::guard('web')->user();
        if ($user) {
            $myBayAlerts = Appointment::where('tenant_id', $tenantId)
                ->where('assigned_mechanic_id', $user->id)
                ->whereNotIn('status', [Appointment::STATUS_CANCELLED])
                ->whereNotNull('mechanic_notified_at')
                ->whereNull('mechanic_acknowledged_at')
                ->count();

            $myBayAlerts += RepairOrder::where('tenant_id', $tenantId)
                ->where('assigned_mechanic_id', $user->id)
                ->whereNotIn('status', [RepairOrder::STATUS_COMPLETED, RepairOrder::STATUS_DELIVERED])
                ->whereNotNull('mechanic_notified_at')
                ->whereNull('mechanic_acknowledged_at')
                ->count();
        }

        return response()->json([
            'ok' => true,
            'badges' => [
                '/messagerie' => $unreadMessages,
                '/rendez-vous' => $pendingAppointments,
                '/depannage-sos' => $sosCount,
                '/reseau-pro' => $unreadB2b,
                '/marketplace-gestion/commandes' => $pendingOrders,
                '/planning-atelier' => $myBayAlerts,
            ],
            'my_bay_alerts' => $myBayAlerts,
        ]);
    }
}
