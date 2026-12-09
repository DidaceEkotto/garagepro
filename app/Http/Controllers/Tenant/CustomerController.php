<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreCustomerRequest;
use App\Mail\ClientReminderMail;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\Customer;
use App\Services\GlobalCustomerService;
use App\Services\GreenApiService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function lookupGlobal(Request $request, GlobalCustomerService $service): JsonResponse
    {
        $this->authorize('create', Customer::class);

        $phone = trim((string) $request->query('phone', ''));
        $idNumber = trim((string) $request->query('id_number', ''));

        if ($phone === '' && $idNumber === '') {
            return response()->json(['found' => false]);
        }

        $global = $service->findByPhoneOrId($phone, $idNumber);
        if (! $global) {
            return response()->json(['found' => false]);
        }

        // Ne retourne que l'identité partagée (jamais de données financières ou privées d'un autre garage)
        return response()->json([
            'found' => true,
            'data' => [
                'name' => $global->name,
                'first_name' => $global->first_name,
                'gender' => $global->gender,
                'id_number' => $global->id_number,
                'phone_dial_code' => $global->phone_dial_code,
                'phone' => $global->phone,
                'email' => $global->email,
                'profession' => $global->profession,
                'date_of_birth' => $global->date_of_birth?->format('Y-m-d'),
                'emergency_contact' => $global->emergency_contact,
            ],
        ]);
    }

    public function index(Request $request, TenantContext $tenantContext): Response
    {
        $this->authorize('viewAny', Customer::class);

        $search = trim((string) $request->query('q', ''));
        $tenant = $tenantContext->getTenant();
        $defaultDialCode = Country::where('code', $tenant?->country ?: 'CM')->value('dial_code') ?? '+237';

        $customers = Customer::query()
            ->with('vehicles')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('billing_code', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('id_number', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhereHas('vehicles', function ($vq) use ($search): void {
                            $vq->where('license_plate', 'like', "%{$search}%");
                        })
                        ->orWhereHas('repairOrders', function ($oq) use ($search): void {
                            $oq->where('order_number', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Tenant/Customers/Index', [
            'customers' => $customers,
            'search' => $search,
            'defaultDialCode' => $defaultDialCode,
            'nextBillingCode' => $this->nextCustomerBillingCode($tenant?->id ?? $tenantContext->id()),
            'countries' => Country::active()->orderBy('name')->get(['code', 'name', 'dial_code']),
        ]);
    }

    public function store(StoreCustomerRequest $request, TenantContext $tenantContext): RedirectResponse
    {
        $data = $request->validated();
        unset($data['photo']);
        $tenantId = $tenantContext->id();
        $bc = strtoupper(trim((string) ($data['billing_code'] ?? '')));
        $data['billing_code'] = $bc !== '' ? $bc : $this->nextCustomerBillingCode($tenantId);

        $tenant = $tenantContext->getTenant();
        $dialCode = trim((string) ($data['phone_dial_code'] ?? ''));
        if ($dialCode === '') {
            $dialCode = Country::where('code', $tenant?->country ?: 'CM')->value('dial_code') ?? '+237';
        }
        $data['phone_dial_code'] = $dialCode;

        $rawPhone = trim((string) $data['phone']);
        $dialDigits = preg_replace('/\D+/', '', $dialCode);
        $phoneDigits = preg_replace('/\D+/', '', $rawPhone);
        if (str_starts_with($rawPhone, '+')) {
            $formattedPhone = $rawPhone;
        } elseif ($dialDigits !== '' && str_starts_with($phoneDigits, $dialDigits)) {
            $formattedPhone = '+'.$phoneDigits;
        } else {
            $formattedPhone = $dialCode.' '.$phoneDigits;
        }

        $data['phone'] = $formattedPhone;
        $data['whatsapp_phone'] = $formattedPhone;

        if ($request->hasFile('photo')) {
            $data['photo_path'] = Storage::disk('public')->putFile('images/customers', $request->file('photo'));
        }

        $customer = Customer::create([
            ...$data,
            'tenant_id' => $tenantContext->id(),
            'agency_id' => $request->session()->get('active_agency_id', $request->user('web')->default_agency_id),
        ]);

        AuditLog::record('customer.created', subject: $customer, actor: $request->user('web'), tenantId: $tenantContext->id(), request: $request);

        return back()->with('success', "Client « {$customer->name} » enregistré.");
    }

    public function update(Request $request, Customer $customer, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $customer);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'billing_code' => ['nullable', 'string', 'max:40'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['homme', 'femme', 'autre'])],
            'id_number' => ['nullable', 'string', 'min:3', 'max:100'],
            'phone_dial_code' => ['nullable', 'string', 'max:15'],
            'phone' => ['required', 'string', 'min:6', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(['particulier', 'entreprise', 'flotte', 'assurance'])],
            'company_name' => ['nullable', 'string', 'max:150'],
            'tax_id' => ['nullable', 'string', 'max:80'],
            'credit_limit' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'profession' => ['nullable', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date'],
            'emergency_contact' => ['nullable', 'string', 'max:150'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ]);

        unset($data['photo']);
        if (array_key_exists('billing_code', $data)) {
            $bc = strtoupper(trim((string) ($data['billing_code'] ?? '')));
            $data['billing_code'] = $bc !== '' ? $bc : null;
        }

        $tenant = $tenantContext->getTenant();
        $dialCode = trim((string) ($data['phone_dial_code'] ?? ''));
        if ($dialCode === '') {
            $dialCode = Country::where('code', $tenant?->country ?: 'CM')->value('dial_code') ?? '+237';
        }
        $data['phone_dial_code'] = $dialCode;

        $rawPhone = trim((string) $data['phone']);
        $dialDigits = preg_replace('/\D+/', '', $dialCode);
        $phoneDigits = preg_replace('/\D+/', '', $rawPhone);
        if (str_starts_with($rawPhone, '+')) {
            $formattedPhone = $rawPhone;
        } elseif ($dialDigits !== '' && str_starts_with($phoneDigits, $dialDigits)) {
            $formattedPhone = '+'.$phoneDigits;
        } else {
            $formattedPhone = $dialCode.' '.$phoneDigits;
        }

        $data['phone'] = $formattedPhone;
        $data['whatsapp_phone'] = $formattedPhone;

        if ($request->hasFile('photo')) {
            if ($customer->photo_path && Storage::disk('public')->exists($customer->photo_path)) {
                Storage::disk('public')->delete($customer->photo_path);
            }
            $data['photo_path'] = Storage::disk('public')->putFile('images/customers', $request->file('photo'));
        }

        $customer->update($data);

        AuditLog::record('customer.updated', subject: $customer, actor: $request->user('web'), tenantId: $tenantContext->id(), request: $request);

        return back()->with('success', "Client « {$customer->name} » mis à jour avec succès.");
    }

    public function destroy(Request $request, Customer $customer, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('delete', $customer);

        $links = [];
        $checks = [
            'véhicule(s)' => $customer->vehicles()->count(),
            'ordre(s) de réparation' => $customer->repairOrders()->count(),
            'devis' => $customer->quotes()->count(),
            'facture(s) / avoir(s)' => $customer->invoices()->count(),
            'réception(s)' => $customer->receptions()->count(),
            'rendez-vous' => $customer->appointments()->count(),
        ];

        foreach ($checks as $label => $count) {
            if ($count > 0) {
                $links[] = "{$count} {$label}";
            }
        }

        if ($links !== []) {
            if (count($links) === 1) {
                $details = $links[0];
            } else {
                $last = array_pop($links);
                $details = implode(', ', $links).' et '.$last;
            }

            return back()->with(
                'error',
                "Suppression impossible : le client « {$customer->name} » est encore rattaché à {$details}. Veuillez d'abord dissocier ou traiter ces éléments."
            );
        }

        $customerName = $customer->name;
        $customerId = $customer->id;
        $customer->delete();

        AuditLog::record(
            action: 'customer.deleted',
            subject: $customer,
            actor: $request->user('web'),
            tenantId: $tenantContext->id(),
            metadata: ['customer_name' => $customerName],
            request: $request
        );

        $referer = (string) $request->headers->get('referer', '');
        if (str_contains($referer, "/clients/{$customerId}")) {
            return redirect()
                ->route('tenant.customers.index')
                ->with('success', "Client « {$customerName} » supprimé avec succès.");
        }

        return back()->with('success', "Client « {$customerName} » supprimé avec succès.");
    }

    public function show(Customer $customer): Response
    {
        $this->authorize('view', $customer);

        $customer->load(['vehicles', 'appointments', 'receptions.vehicle']);

        return Inertia::render('Tenant/Customers/Show', [
            'customer' => $customer,
        ]);
    }

    public function remind(Request $request, Customer $customer, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('view', $customer);

        if (empty($customer->email)) {
            return back()->with('error', "Le client « {$customer->name} » n'a pas d'adresse e-mail enregistrée.");
        }

        $data = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:160'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $tenant = $tenantContext->getTenant();
        Mail::to($customer->email)->send(new ClientReminderMail(
            garageName: $tenant?->name ?? config('app.name', 'MboaCar'),
            clientName: $customer->name,
            subjectLine: $data['subject'],
            bodyText: $data['message'],
        ));

        AuditLog::record('customer.reminded', subject: $customer, actor: $request->user('web'), tenantId: $tenantContext->id(), request: $request);

        return back()->with('success', "Relance envoyée par e-mail à « {$customer->name} » ({$customer->email}).");
    }

    public function remindWhatsapp(
        Request $request,
        Customer $customer,
        TenantContext $tenantContext,
        GreenApiService $greenApi
    ): RedirectResponse {
        $this->authorize('view', $customer);

        $phone = $customer->whatsapp_phone ?: $customer->phone;
        if (empty($phone)) {
            return back()->with('error', "Le client « {$customer->name} » n'a pas de numéro WhatsApp enregistré.");
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $res = $greenApi->sendMessage($phone, $data['message']);
        if (! $res['ok']) {
            return back()->with('error', $res['error'] ?? 'Impossible d\'envoyer le message WhatsApp.');
        }

        AuditLog::record(
            action: 'customer.reminded_whatsapp',
            subject: $customer,
            actor: $request->user('web'),
            tenantId: $tenantContext->id(),
            metadata: ['phone' => $phone],
            request: $request
        );

        return back()->with('success', "Message WhatsApp envoyé à « {$customer->name} » ({$phone}).");
    }

    private function nextCustomerBillingCode(int $tenantId): string
    {
        $seq = Customer::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->count() + 1;

        do {
            $candidate = '411-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $exists = Customer::withoutTenantScope()
                ->where('tenant_id', $tenantId)
                ->whereRaw('UPPER(billing_code) = ?', [$candidate])
                ->exists();
            $seq++;
        } while ($exists);

        return $candidate;
    }
}
