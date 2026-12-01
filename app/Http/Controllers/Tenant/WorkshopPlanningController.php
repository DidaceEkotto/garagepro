<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\RepairOrder;
use App\Models\User;
use App\Services\TenantContext;
use App\Services\WorkshopAssignmentService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkshopPlanningController extends Controller
{
    public function index(Request $request, WorkshopAssignmentService $assignmentService): Response
    {
        $selectedDate = $request->query('date')
            ? Carbon::parse($request->query('date'))->startOfDay()
            : now()->startOfDay();

        $weekStart = $selectedDate->copy()->startOfWeek();
        $weekEnd = $selectedDate->copy()->endOfWeek();

        $appointments = Appointment::with(['customer:id,name,phone', 'vehicle:id,license_plate,brand,model', 'mechanic:id,name'])
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$weekStart, $weekEnd])
            ->whereNotIn('status', [Appointment::STATUS_CANCELLED])
            ->orderBy('scheduled_at')
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'date' => $a->scheduled_at->format('Y-m-d'),
                'time' => $a->scheduled_at->format('H:i'),
                'duration_minutes' => $a->duration_minutes ?? 60,
                'bay_name' => $a->bay_name ?: 'Non affecté',
                'reason' => $a->reason,
                'status' => $a->status,
                'workshop_status' => $a->workshop_status ?: 'planifie',
                'work_started_at' => $a->work_started_at?->format('H:i'),
                'work_finished_at' => $a->work_finished_at?->format('H:i'),
                'mechanic_note' => $a->mechanic_note,
                'mechanic_acknowledged_at' => $a->mechanic_acknowledged_at?->format('d/m H:i'),
                'customer' => $a->customer,
                'vehicle' => $a->vehicle,
                'mechanic' => $a->mechanic,
                'assigned_mechanic_id' => $a->assigned_mechanic_id,
            ]);

        $repairOrders = RepairOrder::with(['customer:id,name', 'vehicle:id,license_plate,brand,model', 'mechanic:id,name'])
            ->whereNotIn('status', [RepairOrder::STATUS_DELIVERED, 'annule', RepairOrder::STATUS_COMPLETED])
            ->orderByDesc('id')
            ->take(40)
            ->get(['id', 'order_number', 'customer_id', 'vehicle_id', 'assigned_mechanic_id', 'bay_name', 'status', 'priority', 'mechanic_note', 'mechanic_acknowledged_at', 'created_at']);

        // Pont 1 à Pont 8 + Zone Diagnostic 1 à 3 (plus d'éventuels anciens noms personnalisés)
        $defaultBays = Appointment::WORKSHOP_BAYS;
        $existingBays = $appointments->pluck('bay_name')
            ->filter(fn ($b) => $b && $b !== 'Non affecté' && $b !== 'Zone Diagnostic')
            ->unique()
            ->values()
            ->all();
        $bays = array_values(array_unique(array_merge($defaultBays, $existingBays)));

        $weekDays = collect(range(0, 6))->map(function ($offset) use ($weekStart) {
            $d = $weekStart->copy()->addDays($offset);

            return [
                'date' => $d->format('Y-m-d'),
                'label' => $d->locale('fr')->isoFormat('ddd D MMM'),
                'isToday' => $d->isToday(),
            ];
        })->all();

        // Suivi en direct de ce que fait chaque mécanicien pour le gérant / propriétaire
        $liveTracker = Appointment::with(['mechanic:id,name', 'vehicle:id,license_plate,brand,model', 'customer:id,name'])
            ->whereNotNull('assigned_mechanic_id')
            ->whereNotIn('status', [Appointment::STATUS_CANCELLED])
            ->where(function ($q) {
                $q->whereIn('workshop_status', ['sur_pont', 'en_pause'])
                    ->orWhereDate('scheduled_at', now()->toDateString())
                    ->orWhereDate('work_finished_at', now()->toDateString());
            })
            ->orderByRaw("CASE WHEN workshop_status = 'sur_pont' THEN 0 WHEN workshop_status = 'en_pause' THEN 1 WHEN workshop_status = 'planifie' THEN 2 ELSE 3 END")
            ->orderByDesc('updated_at')
            ->take(30)
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'bay_name' => $a->bay_name ?: 'Non affecté',
                'workshop_status' => $a->workshop_status ?: 'planifie',
                'mechanic_name' => $a->mechanic?->name ?? 'Mécanicien',
                'vehicle_label' => trim(($a->vehicle?->license_plate ?? '').' '.($a->vehicle?->brand ?? '').' '.($a->vehicle?->model ?? '')),
                'customer_name' => $a->customer?->name,
                'scheduled_time' => $a->scheduled_at?->format('H:i'),
                'work_started_at' => $a->work_started_at?->format('H:i'),
                'work_finished_at' => $a->work_finished_at?->format('H:i'),
                'mechanic_note' => $a->mechanic_note,
                'acknowledged' => $a->mechanic_acknowledged_at !== null,
                'updated_ago' => $a->updated_at?->diffForHumans(),
            ])
            ->values();

        $user = Auth::guard('web')->user();

        return Inertia::render('Tenant/Planning/Index', [
            'selectedDate' => $selectedDate->format('Y-m-d'),
            'weekDays' => $weekDays,
            'bays' => $bays,
            'appointments' => $appointments,
            'repairOrders' => $repairOrders,
            'mechanics' => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'liveTracker' => $liveTracker,
            'myWorkspace' => $user ? $assignmentService->mechanicWorkspaceData($user->id) : null,
        ]);
    }

    public function assignAppointment(
        Request $request,
        Appointment $appointment,
        TenantContext $tenantContext,
        WorkshopAssignmentService $assignmentService
    ): RedirectResponse {
        $tenantId = $tenantContext->id();

        $validated = $request->validate([
            'bay_name' => ['nullable', 'string', 'max:60'],
            'assigned_mechanic_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenantId)],
        ]);

        $prevMechanic = $appointment->assigned_mechanic_id;
        $prevBay = $appointment->bay_name;

        $appointment->update([
            'bay_name' => $validated['bay_name'] ?: null,
            'assigned_mechanic_id' => $validated['assigned_mechanic_id'] ?: null,
        ]);

        if ($appointment->assigned_mechanic_id) {
            $assignmentService->notifyMechanicOfAppointment($appointment, $prevMechanic, $prevBay);
        }

        return back()->with('success', $appointment->assigned_mechanic_id
            ? 'Pont et mécanicien affectés — le professionnel a été alerté.'
            : 'Pont mis à jour.');
    }

    public function assignRepairOrder(
        Request $request,
        RepairOrder $repairOrder,
        TenantContext $tenantContext,
        WorkshopAssignmentService $assignmentService
    ): RedirectResponse {
        $tenantId = $tenantContext->id();

        $validated = $request->validate([
            'assigned_mechanic_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenantId)],
            'bay_name' => ['nullable', 'string', 'max:60'],
        ]);

        $prevMechanic = $repairOrder->assigned_mechanic_id;
        $prevBay = $repairOrder->bay_name;

        $payload = [];
        if (array_key_exists('assigned_mechanic_id', $validated)) {
            $payload['assigned_mechanic_id'] = $validated['assigned_mechanic_id'] ?: null;
        }
        if (array_key_exists('bay_name', $validated)) {
            $payload['bay_name'] = $validated['bay_name'] ?: null;
        }

        if (! empty($payload)) {
            $repairOrder->update($payload);
        }

        if ($repairOrder->assigned_mechanic_id) {
            $assignmentService->notifyMechanicOfRepairOrder($repairOrder, $prevMechanic, $prevBay);
        }

        return back()->with('success', 'Affectation OR mise à jour et professionnel alerté.');
    }

    public function acknowledgeAssignments(Request $request): RedirectResponse
    {
        $user = $request->user('web');
        if (! $user) {
            abort(403);
        }

        Appointment::where('assigned_mechanic_id', $user->id)
            ->whereNull('mechanic_acknowledged_at')
            ->update(['mechanic_acknowledged_at' => now()]);

        RepairOrder::where('assigned_mechanic_id', $user->id)
            ->whereNull('mechanic_acknowledged_at')
            ->update(['mechanic_acknowledged_at' => now()]);

        return back()->with('success', 'Affectations confirmées comme lues.');
    }

    public function updateAppointmentProgress(Request $request, Appointment $appointment): RedirectResponse
    {
        $user = $request->user('web');
        if (! $user) {
            abort(403);
        }

        // Le mécanicien affecté ou un responsable peut mettre à jour l'avancement
        if ((int) $appointment->assigned_mechanic_id !== (int) $user->id && ! $user->hasAnyRole(['gerant', 'admin', 'chef_atelier', 'receptionniste'])) {
            abort(403);
        }

        $validated = $request->validate([
            'workshop_status' => ['required', Rule::in(['planifie', 'sur_pont', 'en_pause', 'termine'])],
            'mechanic_note' => ['nullable', 'string', 'max:255'],
        ]);

        $updates = [
            'workshop_status' => $validated['workshop_status'],
            'mechanic_acknowledged_at' => $appointment->mechanic_acknowledged_at ?? now(),
        ];

        if (array_key_exists('mechanic_note', $validated)) {
            $updates['mechanic_note'] = $validated['mechanic_note'] ?: null;
        }

        if ($validated['workshop_status'] === 'sur_pont' && ! $appointment->work_started_at) {
            $updates['work_started_at'] = now();
            $updates['status'] = Appointment::STATUS_RECEIVED;
        }

        if ($validated['workshop_status'] === 'termine') {
            $updates['work_finished_at'] = now();
            $updates['status'] = Appointment::STATUS_RECEIVED;
        }

        $appointment->update($updates);

        return back()->with('success', 'Avancement sur le pont mis à jour.');
    }

    public function updateRepairOrderProgress(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        $user = $request->user('web');
        if (! $user) {
            abort(403);
        }

        if ((int) $repairOrder->assigned_mechanic_id !== (int) $user->id && ! $user->hasAnyRole(['gerant', 'admin', 'chef_atelier', 'receptionniste'])) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                RepairOrder::STATUS_DIAGNOSTIC,
                RepairOrder::STATUS_IN_PROGRESS,
                RepairOrder::STATUS_PAUSED,
                RepairOrder::STATUS_WAITING_PARTS,
                RepairOrder::STATUS_QUALITY_CHECK,
                RepairOrder::STATUS_COMPLETED,
            ])],
            'mechanic_note' => ['nullable', 'string', 'max:255'],
        ]);

        $updates = [
            'status' => $validated['status'],
            'mechanic_acknowledged_at' => $repairOrder->mechanic_acknowledged_at ?? now(),
        ];

        if (array_key_exists('mechanic_note', $validated)) {
            $updates['mechanic_note'] = $validated['mechanic_note'] ?: null;
        }

        $repairOrder->update($updates);

        return back()->with('success', 'Statut de l\'OR mis à jour.');
    }
}
