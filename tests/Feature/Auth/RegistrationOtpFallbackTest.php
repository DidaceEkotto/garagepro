<?php

namespace Tests\Feature\Auth;

use App\Mail\RegistrationOtpMail;
use App\Models\Country;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationOtpFallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_falls_back_to_email_otp_when_greenapi_returns_466_quota_exceeded(): void
    {
        Mail::fake();

        config([
            'services.greenapi.url' => 'https://api.green-api.com',
            'services.greenapi.id_instance' => '123456',
            'services.greenapi.api_token_instance' => 'token-abc',
        ]);

        Http::fake([
            'https://api.green-api.com/*' => Http::response(['message' => 'Quota exceeded'], 466),
        ]);

        Country::firstOrCreate(
            ['code' => 'CM'],
            [
                'name' => 'Cameroun',
                'dial_code' => '+237',
                'is_active' => true,
            ]
        );

        $response = $this->post('/inscription', [
            'garage_name' => 'Pieces Auto Douala',
            'slug' => 'pieces-auto-douala',
            'type' => 'boutique_pieces',
            'owner_name' => 'Jean Test',
            'email' => 'jean.pieces@mboacar.test',
            'country' => 'CM',
            'city' => 'Douala',
            'phone' => '699112233',
        ]);

        $response->assertRedirect(route('register.otp'));
        $response->assertSessionHas('warning');

        $pending = session('pending_registration');
        $this->assertNotNull($pending);
        $this->assertSame('email', $pending['channel']);

        Mail::assertSent(RegistrationOtpMail::class, fn ($mail) => $mail->hasTo('jean.pieces@mboacar.test'));
    }
}
