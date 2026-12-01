<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Employee;
use App\Models\RepairOrder;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class WorkshopAssignmentService
{
    public function __construct(private readonly GreenApiService $greenApi)
    {
    }

    public function notifyMechanicOfAppointment(
        Appointment $appointment,
        ?int $previousMechanicId = null,
        ?string $previousBay = null
    ): void {
        if (! $appointment->assigned_mechanic_id) {
            return;
        }

        $changedMechanic = (int) $appointment->assigned_mechanic_id !== (int) $previousMechanicId;
        $changedBay = (string) ($appointment->bay_name ?? '') !== (string) ($previousBay ?? '');

        if (! $changedMechanic && ! $changedBay && $appointment->mechanic_notified_at !== null) {
            return;
        }

        $appointment->forceFill([
            'mechanic_notified_at' => now(),
            'mechanic_acknowledged_at' => null,
        ])->saveQuietly();

        $appointment->loadMissing(['mechanic', 'vehicle', 'customer', 'tenant']);
        $mechanic = $appointment->mechanic;
        if (! $mechanic) {
            return;
        }

        $phone = $this->resolveMechanicPhone($mechanic);
        if ($phone === '' || ! $this->greenApi->isConfigured()) {
            return;
        }

        $bay = $appointment->bay_name ?: 'Atelier';
        $plate = $appointment->vehicle?->license_plate ?: 'Véhicule client';
        $vehicleModel = trim(($appointment->vehicle?->brand ?? '').' '.($appointment->vehicle?->model ?? ''));
        $clientName = $appointment->customer?->name ?: 'Client';
        $when = $appointment->scheduled_at?->format('d/m/Y à H:i') ?? 'Immédiat';
        $garageName = $appointment->tenant?->name ?? 'Atelier';

        $msg = "🔧 *NOUVELLE AFFECTATION PONT / BAIE ({$garageName})*\n\n"
            ."Bonjour {$mechanic->name},\n"
            ."Vous êtes affecté sur : *{$bay}*\n"
            ."🚗 *Véhicule :* {$plate}".($vehicleModel !== '' ? " ({$vehicleModel})" : '')."\n"
            ."👤 *Client :* {$clientName}\n"
            ."🕒 *Prévu :* {$when}\n\n"
            ."Connectez-vous à votre espace pour démarrer et suivre l'intervention :\n"
            .url('/tableau-de-bord');

        try {
            $this->greenApi->sendMessage($phone, $msg);
        } catch (\Throwable $e) {
            Log::warning('Mechanic WhatsApp alert failed (non-blocking)', ['error' => $e->getMessage()]);
        }
    }

    public function notifyMechanicOfRepairOrder(
        RepairOrder $repairOrder,
        ?int $previousMechanicId = null,
        ?string $previousBay = null
    ): void {
        if (! $repairOrder->assigned_mechanic_id) {
            return;
        }

        $changedMechanic = (int) $repairOrder->assigned_mechanic_id !== (int) $previousMechanicId;
        $changedBay = (string) ($repairOrder->bay_name ?? '') !== (string) ($previousBay ?? '');

        if (! $changedMechanic && ! $changedBay && $repairOrder->mechanic_notified_at !== null) {
            return;
        }

        $repairOrder->forceFill([
            'mechanic_notified_at' => now(),
            'mechanic_acknowledged_at' => null,
        ])->saveQuietly();

        $repairOrder->loadMissing(['mechanic', 'vehicle', 'customer', 'tenant']);
        $mechanic = $repairOrder->mechanic;
        if (! $mechanic) {
            return;
        }

        $phone = $this->resolveMechanicPhone($mechanic);
        if ($phone === '' || ! $this->greenApi->isConfigured()) {
            return;
        }

        $bay = $repairOrder->bay_name ?: 'Atelier';
        $plate = $repairOrder->vehicle?->license_plate ?: 'Véhicule';
        $garageName = $repairOrder->tenant?->name ?? 'Atelier';

        $msg = "🔧 *NOUVEL ORDRE DE RÉPARATION AFFECTÉ ({$garageName})*\n\n"
            ."Bonjour {$mechanic->name},\n"
            ."Vous êtes affecté à l'OR *{$repairOrder->order_number}* sur : *{$bay}*\n"
            ."🚗 *Véhicule :* {$plate}\n\n"
            ."Accédez à votre poste ici :\n"
            .url('/tableau-de-bord');

        try {
            $this->greenApi->sendMessage($phone, $msg);
        } catch (\Throwable $e) {
            Log::warning('Mechanic OR WhatsApp alert failed (non-blocking)', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Données du poste mécanicien connecté : ses ponts/RDV assignés + ses OR actifs + alertes non lues.
     */
    public function mechanicWorkspaceData(int $userId): array
    {
        $appointments = Appointment::with(['customer:id,name,phone', 'vehicle:id,license_plate,brand,model'])
            ->where('assigned_mechanic_id', $userId)
            ->whereNotIn('status', [Appointment::STATUS_CANCELLED])
            ->where(function ($q) {
                $q->whereIn('workshop_status', ['sur_pont', 'en_pause'])
                    ->orWhere(function ($sub) {
                        $sub->where('workshop_status', '!=', 'termine')
                            ->where(function ($d) {
                                $d->whereNull('scheduled_at')
                                    ->orWhere('scheduled_at', '>=', now()->startOfDay()->subDays(1));
                            });
                    });
            })
            ->orderByRaw("CASE WHEN workshop_status = 'sur_pont' THEN 0 WHEN workshop_status = 'en_pause' THEN 1 ELSE 2 END")
            ->orderBy('scheduled_at')
            ->limit(25)
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'bay_name' => $a->bay_name ?: 'Non affecté',
                'reason' => $a->reason,
                'workshop_status' => $a->workshop_status ?: 'planifie',
                'scheduled_at_formatted' => $a->scheduled_at?->format('d/m/Y H:i') ?? 'Immédiat',
                'work_started_at' => $a->work_started_at?->toIso8601String(),
                'work_started_label' => $a->work_started_at?->format('H:i'),
                'mechanic_note' => $a->mechanic_note,
                'is_new_alert' => $a->mechanic_notified_at !== null && $a->mechanic_acknowledged_at === null,
                'customer' => $a->customer,
                'vehicle' => $a->vehicle,
            ])
            ->values();

        $repairOrders = RepairOrder::with(['customer:id,name', 'vehicle:id,license_plate,brand,model'])
            ->where('assigned_mechanic_id', $userId)
            ->whereNotIn('status', [RepairOrder::STATUS_COMPLETED, RepairOrder::STATUS_DELIVERED])
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (RepairOrder $ro) => [
                'id' => $ro->id,
                'order_number' => $ro->order_number,
                'bay_name' => $ro->bay_name ?: 'Atelier',
                'status' => $ro->status,
                'priority' => $ro->priority,
                'mechanic_note' => $ro->mechanic_note,
                'is_new_alert' => $ro->mechanic_notified_at !== null && $ro->mechanic_acknowledged_at === null,
                'customer' => $ro->customer,
                'vehicle' => $ro->vehicle,
            ])
            ->values();

        $unacknowledgedCount = $appointments->where('is_new_alert', true)->count()
            + $repairOrders->where('is_new_alert', true)->count();

        return [
            'appointments' => $appointments,
            'repairOrders' => $repairOrders,
            'unacknowledgedCount' => $unacknowledgedCount,
        ];
    }

    private function resolveMechanicPhone(User $mechanic): string
    {
        if (! empty($mechanic->phone)) {
            return trim((string) $mechanic->phone);
        }

        $empPhone = Employee::where('user_id', $mechanic->id)->value('phone');

        return trim((string) ($empPhone ?? ''));
    }
}
