<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VerifyRecaptchaTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_is_rejected_before_authentication_without_captcha(): void
    {
        Http::fake();

        $this->postJson(route('admin.login.store'), [
            'email' => 'admin@example.test',
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.g-recaptcha-response.0', 'Silakan selesaikan verifikasi keamanan terlebih dahulu.');

        Http::assertNothingSent();
    }

    public function test_valid_captcha_is_verified_with_google_before_admin_authentication(): void
    {
        config(['services.recaptcha.secret_key' => 'test-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true]),
        ]);

        $this->postJson(route('admin.login.store'), [
            'email' => 'admin@example.test',
            'password' => 'incorrect-password',
            'g-recaptcha-response' => 'test-response-token',
        ])->assertUnprocessable();

        Http::assertSent(fn ($request) =>
            $request->url() === 'https://www.google.com/recaptcha/api/siteverify'
            && $request['secret'] === 'test-secret'
            && $request['response'] === 'test-response-token'
        );
    }
}
