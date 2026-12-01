<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Mail\RegistrationOtpMail;
use App\Models\AuditLog;
use App\Services\GreenApiService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PhoneVerificationController extends Controller
{
    public function sendCode(
        Request $request,
        TenantContext $tenantContext,
        GreenApiService $greenApi
    ): JsonResponse {
        $tenant = $tenantContext->getTenant();
        $user = $request->user('web');

        if (! $tenant || ! $user) {
            abort(403);
        }

        if (! $user->isAccountOwner() && ! $user->hasRole('gerant')) {
            return response()->json([
                'ok' => false,
                'message' => 'Seul le propriétaire ou un gérant peut valider le numéro WhatsApp de l\'établissement.',
            ], 403);
        }

        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'min:6', 'max:30'],
        ]);

        $phone = trim((string) ($validated['phone'] ?? $tenant->phone ?? $user->phone ?? ''));
        if ($phone === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Veuillez renseigner un numéro WhatsApp valide.',
            ], 422);
        }

        $sessionKey = "tenant_phone_otp_{$tenant->id}";
        $existing = $request->session()->get($sessionKey);
        if (is_array($existing) && now()->timestamp < (int) ($existing['resend_available_at'] ?? 0)) {
            $remaining = (int) $existing['resend_available_at'] - now()->timestamp;

            return response()->json([
                'ok' => false,
                'message' => "Veuillez patienter encore {$remaining} seconde(s) avant de redemander un code.",
                'cooldown' => $remaining,
            ], 429);
        }

        $code = $this->generateOtpCode();
        $channel = 'whatsapp';
        $message = "Un code de vérification à 5 caractères vient d'être envoyé sur WhatsApp ({$phone}).";

        $sendResult = $greenApi->sendMessage(
            $phone,
            "MboaCar : Votre code de vérification WhatsApp pour {$tenant->name} est {$code}. Valable pendant 5 minutes."
        );

        if (! $sendResult['ok']) {
            $email = trim((string) ($tenant->email ?: $user->email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                try {
                    Mail::to($email)->send(new RegistrationOtpMail($code, $tenant->name));
                    $channel = 'email';
                    $message = "WhatsApp est momentanément indisponible. Un code de vérification à 5 caractères a été envoyé par e-mail ({$email}).";
                } catch (\Throwable $e) {
                    Log::error('Tenant deferred phone OTP email fallback failed', [
                        'tenant_id' => $tenant->id,
                        'whatsapp_error' => $sendResult['error'] ?? null,
                        'mail_error' => $e->getMessage(),
                    ]);

                    return response()->json([
                        'ok' => false,
                        'message' => 'Nos services WhatsApp et e-mail sont momentanément indisponibles. Veuillez réessayer dans quelques minutes.',
                    ], 503);
                }
            } else {
                return response()->json([
                    'ok' => false,
                    'message' => $sendResult['error'] ?? 'Impossible d\'envoyer le code WhatsApp pour le moment.',
                ], 503);
            }
        }

        if ($phone !== $tenant->phone) {
            $tenant->update(['phone' => $phone]);
        }

        $request->session()->put($sessionKey, [
            'phone' => $phone,
            'otp_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(5)->timestamp,
            'resend_available_at' => now()->addMinutes(2)->timestamp,
            'channel' => $channel,
        ]);

        return response()->json([
            'ok' => true,
            'channel' => $channel,
            'phone' => $phone,
            'message' => $message,
        ]);
    }

    public function verifyCode(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $tenant = $tenantContext->getTenant();
        $user = $request->user('web');

        if (! $tenant || ! $user) {
            abort(403);
        }

        if (! $user->isAccountOwner() && ! $user->hasRole('gerant')) {
            return response()->json([
                'ok' => false,
                'message' => 'Seul le propriétaire ou un gérant peut valider le numéro WhatsApp de l\'établissement.',
            ], 403);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'size:5'],
        ]);

        $sessionKey = "tenant_phone_otp_{$tenant->id}";
        $pending = $request->session()->get($sessionKey);

        if (! is_array($pending) || empty($pending['otp_hash'])) {
            return response()->json([
                'ok' => false,
                'message' => 'Aucun code en cours. Cliquez d\'abord sur « Envoyer le code ».',
            ], 422);
        }

        if (now()->timestamp > (int) ($pending['expires_at'] ?? 0)) {
            return response()->json([
                'ok' => false,
                'message' => 'Ce code a expiré (validité 5 minutes). Veuillez demander un nouveau code.',
            ], 422);
        }

        $inputCode = strtoupper(trim($validated['code']));
        if (! Hash::check($inputCode, (string) $pending['otp_hash'])) {
            return response()->json([
                'ok' => false,
                'message' => 'Code de vérification incorrect. Veuillez réessayer.',
            ], 422);
        }

        $tenant->update([
            'phone' => $pending['phone'] ?? $tenant->phone,
            'phone_verified_at' => now(),
            'phone_verification_deadline' => null,
        ]);

        $request->session()->forget($sessionKey);

        AuditLog::record(
            'tenant.phone_verified',
            subject: $tenant,
            actor: $user,
            tenantId: $tenant->id,
            request: $request,
            metadata: ['channel' => $pending['channel'] ?? 'whatsapp', 'phone' => $tenant->phone]
        );

        return response()->json([
            'ok' => true,
            'message' => 'Votre numéro WhatsApp a été vérifié avec succès ! Votre espace est 100 % actif.',
        ]);
    }

    private function generateOtpCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $code = '';
        for ($i = 0; $i < 5; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
