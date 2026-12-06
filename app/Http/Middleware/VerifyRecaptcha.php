<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class VerifyRecaptcha
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->input('g-recaptcha-response');

        if (empty($token)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Silakan selesaikan verifikasi keamanan terlebih dahulu.',
                    'errors' => ['g-recaptcha-response' => ['Silakan selesaikan verifikasi keamanan terlebih dahulu.']],
                ], 422);
            }

            return back()
                ->withErrors([
                    'g-recaptcha-response' =>
                        'Silakan selesaikan verifikasi keamanan terlebih dahulu.',
                ])
                ->withInput($request->except([
                    'password',
                    'g-recaptcha-response',
                ]));
        }

        $secret = config('services.recaptcha.secret_key');
        if (! is_string($secret) || trim($secret) === '') {
            $message = 'Layanan verifikasi sedang tidak tersedia. Silakan coba beberapa saat lagi.';

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $message,
                    'errors' => ['g-recaptcha-response' => [$message]],
                ], 503);
            }

            return back()
                ->withErrors(['g-recaptcha-response' => $message])
                ->withInput($request->except(['password', 'g-recaptcha-response']));
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ]);

            if (
                !$response->successful() ||
                !$response->json('success')
            ) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Verifikasi keamanan gagal. Silakan coba kembali.',
                        'errors' => ['g-recaptcha-response' => ['Verifikasi keamanan gagal. Silakan coba kembali.']],
                    ], 422);
                }

                return back()
                    ->withErrors([
                        'g-recaptcha-response' =>
                            'Verifikasi gagal. Silakan coba kembali.',
                    ])
                    ->withInput($request->except([
                        'password',
                        'g-recaptcha-response',
                    ]));
            }
        } catch (\Throwable $e) {
            report($e);

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Layanan verifikasi sedang tidak tersedia. Silakan coba beberapa saat lagi.',
                    'errors' => ['g-recaptcha-response' => ['Layanan verifikasi sedang tidak tersedia. Silakan coba beberapa saat lagi.']],
                ], 503);
            }

            return back()
                ->withErrors([
                    'g-recaptcha-response' =>
                        'Layanan verifikasi sedang tidak tersedia. Silakan coba lagi.',
                ])
                ->withInput($request->except([
                    'password',
                    'g-recaptcha-response',
                ]));
        }

        return $next($request);
    }
}
