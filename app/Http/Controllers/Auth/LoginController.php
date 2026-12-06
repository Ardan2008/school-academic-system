<?php

namespace App\Http\Controllers\Auth;

use App\Auth\RoleSessionGuard;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use App\Support\LoginIdentifier;
use App\Support\LoginLockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Facades\JWTAuth;

class LoginController extends Controller
{
    public function showLoginForm(Request $request)
    {
        // Form login sengaja tidak di-redirect otomatis ke dashboard bila user
        // sudah login, supaya bisa memilih role lain dan login dengan kredensial berbeda.
        $role = (string) $request->session()->get('login.role', 'guru');

        if (! in_array($role, LoginIdentifier::portalRoles(), true)) {
            $role = 'guru';
        }

        return view('auth.login', [
            'lock' => $this->lockState($request, ['guru:', 'siswa:']),
            'attempts' => $this->attemptState($request, ['guru:', 'siswa:']),
            'roles' => LoginIdentifier::frontendPayload(LoginIdentifier::portalRoles()),
            'selectedRole' => $role,
        ]);
    }

    public function showAdminLoginForm(Request $request)
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('dashboard.admin.index');
        }

        return view('auth.admin-login', [
            'lock' => $this->lockState($request, ['admin:']),
            'attempts' => $this->attemptState($request, ['admin:']),
            'identifierError' => $this->firstError($request, ['email', 'role']),
            'passwordError' => $this->firstError($request, ['password']),
        ]);
    }

    public function login(Request $request)
    {
        $isAdminEndpoint = $request->routeIs('admin.login.store');
        $allowedRoles = $isAdminEndpoint ? ['admin'] : LoginIdentifier::portalRoles();
        $role = $isAdminEndpoint ? 'admin' : (string) $request->input('role', '');

        if (! in_array($role, $allowedRoles, true)) {
            return $this->sendLoginFailed(['role' => 'Pilih role yang valid.'], $request);
        }

        $field = LoginIdentifier::field($role);
        $data = $request->all();
        $data['role'] = $role;

        $validator = Validator::make(
            $data,
            [
                'role' => ['required', Rule::in($allowedRoles)],
                $field => LoginIdentifier::rules($role),
                'password' => ['required', 'string'],
            ],
            LoginIdentifier::messages($role)
        );

        $request->session()->put('login.role', $role);

        if ($validator->fails()) {
            return $this->sendLoginFailed(
                $this->relabelErrors($validator->errors()->toArray(), $role),
                $request
            );
        }

        $identifier = LoginIdentifier::normalize($role, (string) $validator->validated()[$field]);
        $password = (string) $validator->validated()['password'];
        $lockKey = LoginIdentifier::lockKey($role, $identifier);

        // 1) Akun masih terkunci -> tolak percobaan login (termasuk password benar).
        if ($remaining = LoginLockout::remaining($lockKey)) {
            $request->session()->put('login.lock_key', $lockKey);
            $request->session()->put('login.attempt_key', $lockKey);

            return $this->sendLocked(
                'Terlalu banyak percobaan login. Akun sementara dikunci.',
                $field,
                $lockKey,
                $remaining,
                $request
            );
        }

        // Catat kegagalan login. Lockout aktif mulai kegagalan ke-5.
        $loginFailed = function (string $message) use ($request, $field, $lockKey) {
            $state = LoginLockout::recordFailure($lockKey);

            $request->session()->put('login.attempt_key', $lockKey);

            // Belum mencapai batas kegagalan -> cukup tampilkan error login biasa.
            if ($state['retry_after'] === null) {
                return $this->sendLoginFailed([$field => $message], $request, $state['attempts']);
            }

            // Kegagalan ke-5 ke atas -> akun terkunci, tampilkan countdown.
            $request->session()->put('login.lock_key', $lockKey);

            return $this->sendLocked($message, $field, $lockKey, $state['retry_after'], $request);
        };

        $user = LoginIdentifier::findUser($role, $identifier);

        if (! $user) {
            return $loginFailed(LoginIdentifier::label($role).' atau password salah');
        }

        if (! $user->is_active) {
            return $this->sendLoginFailed(
                [$field => 'Akun sedang tidak aktif. Hubungi admin sekolah.'],
                $request
            );
        }

        // Cocokkan password pada akun hasil lookup role + identifier, lalu
        // terbitkan JWT. Password dicek langsung terhadap hash milik user
        // sehingga identifier NIP/NIS tetap bisa dipakai walau email kosong.
        if (! Hash::check($password, (string) $user->password)) {
            return $loginFailed(LoginIdentifier::label($role).' atau password salah');
        }

        try {
            $token = JWTAuth::fromUser($user);
        } catch (JWTException $e) {
            return $loginFailed('Terjadi kesalahan saat autentikasi, coba lagi');
        }

        LoginLockout::reset($lockKey);

        $guard = $user->role;

        // Cek sebelum state login dibersihkan. Sesi yang sudah membawa identitas
        // login tidak perlu memutar ID lagi; rotasi cukup sekali saat sesi tamu
        // berubah menjadi sesi terautentikasi.
        $sessionTerautentikasi = false;
        foreach (['web', 'admin', 'guru', 'siswa'] as $guardName) {
            try {
                if ($request->session()->has(Auth::guard($guardName)->getName())) {
                    $sessionTerautentikasi = true;
                    break;
                }
            } catch (\Throwable $e) {
            }
        }

        // Bersihkan hanya state milik role yang sedang login. State role lain
        // pada sesi/browser yang sama dibiarkan utuh agar tiap tab tetap
        // terisolasi dan login role baru tidak menendang role yang sedang aktif.
        foreach (array_keys($request->session()->all()) as $key) {
            if (str_starts_with($key, "login_{$guard}_")
                || str_starts_with($key, "remember_{$guard}_")
                || $key === "jwt_token_{$guard}") {
                $request->session()->forget($key);
            }
        }
        $request->session()->forget([
            'login.lock_key',
            'login.attempt_key',
            'login.role',
        ]);

        // Buang seluruh instance guard yang ter-cache agar tidak ada sisa
        // referensi user dari sesi sebelumnya (pengganti setUser(null) yang
        // tidak menerima null secara type-safe).
        Auth::forgetGuards();

        // Rotasi & penghancuran ID sesi lama tetap dilakukan pada login pertama
        // (tamu -> login) untuk mencegah session fixation. Login role berikutnya
        // pada browser yang sama memakai ID sesi yang sudah terautentikasi supaya
        // cookie lama di tab lain tidak kehilangan sesi role tersebut.
        if (! $sessionTerautentikasi) {
            Auth::guard('web')->login($user);
        } else {
            $request->session()->put(Auth::guard('web')->getName(), $user->getAuthIdentifier());
        }

        if (in_array($guard, ['admin', 'guru', 'siswa'], true)) {
            try {
                $roleGuard = Auth::guard($guard);

                if ($roleGuard instanceof RoleSessionGuard) {
                    $roleGuard->loginWithoutRegeneratingSession($user);
                } else {
                    $roleGuard->login($user);
                }
            } catch (\Throwable $e) {
            }
        }
        $request->session()->put("jwt_token_{$guard}", $token);
        $request->session()->put('jwt_token', $token);
        $request->session()->put('login.role', $user->role);

        app(ActivityLogger::class)->record(ActivityLog::TIPE_AUTH, 'Berhasil login ke sistem.', $user);

        $needsPasswordSetup = $user->must_change_password && $user->role !== 'admin';

        // Arahkan ke dashboard khusus role agar URL menempelkan identitas role
        // pada tab. Dengan begitu refresh tab tidak bergantung pada guard `web`
        // (yang berisi role terakhir login) dan tetap menampilkan role yang benar
        // walau ada role lain yang login di tab lain pada browser yang sama.
        $redirect = $needsPasswordSetup
            ? route('password.setup')
            : match ($user->role) {
                'admin' => route('dashboard.admin.index'),
                'guru' => route('dashboard.guru.index'),
                default => route('dashboard.siswa.index'),
            };

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Login berhasil, silakan lanjutkan.',
                'data' => [
                    'token' => $token,
                    'role' => $user->role,
                    'must_change_password' => $needsPasswordSetup,
                    'redirect' => $redirect,
                ],
            ]);
        }

        // `intended` bisa berasal dari halaman role lain (mis. logout dari
        // admin, membuka Data Siswa admin, lalu login sebagai guru). Redirect
        // ke URL tersebut akan menghasilkan 403. Terima hanya intended yang
        // masih berada di dashboard role yang baru saja login, dan jangan
        // pakai intended sama sekali pada login pertama yang wajib ubah password.
        $storedIntended = $request->session()->pull('url.intended');
        $intended = $needsPasswordSetup
            ? null
            : $this->intendedForRole($storedIntended, $user->role);

        return redirect()->to($intended ?? $redirect);
    }

    /**
     * Amankan redirect `url.intended`: hanya halaman milik role yang sedang
     * login yang boleh dipakai. Path buatan ini juga membuang host luar apa pun
     * supaya redirect tidak bisa keluar dari aplikasi.
     */
    protected function intendedForRole(mixed $intended, string $role): ?string
    {
        if (! is_string($intended) || $intended === '') {
            return null;
        }

        $path = rtrim((string) parse_url($intended, PHP_URL_PATH), '/');
        $prefix = '/dashboard/'.$role;

        if ($path !== $prefix && ! str_starts_with($path, $prefix.'/')) {
            return null;
        }

        $query = (string) parse_url($intended, PHP_URL_QUERY);

        return $path.($query !== '' ? '?'.$query : '');
    }

    protected function lockState(Request $request, array $prefixes): ?array
    {
        $key = $request->session()->get('login.lock_key');

        if (! is_string($key) || $key === '' || ! $this->keyMatches($key, $prefixes)) {
            return null;
        }

        $remaining = LoginLockout::remaining($key);

        return $remaining !== null ? ['key' => $key, 'retry_after' => $remaining] : null;
    }

    protected function attemptState(Request $request, array $prefixes): int
    {
        $key = $request->session()->get('login.attempt_key');

        if (! is_string($key) || $key === '' || ! $this->keyMatches($key, $prefixes)) {
            return 0;
        }

        return LoginLockout::attempts($key);
    }

    protected function keyMatches(string $key, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    protected function firstError(Request $request, array $keys): ?string
    {
        $errors = $request->session()->get('errors');

        foreach ($keys as $key) {
            $message = null;

            if ($errors instanceof ViewErrorBag) {
                $message = $errors->first($key);
            } elseif (is_array($errors)) {
                $bag = $errors['default'] ?? $errors;

                if (is_array($bag)) {
                    $messages = $bag['messages'][$key] ?? $bag[$key] ?? null;
                    $message = is_array($messages) ? reset($messages) : $messages;
                }
            }

            if (is_string($message) && $message !== '') {
                return $message;
            }
        }

        return null;
    }

    public function logout(Request $request)
    {
        $requestedRole = (string) $request->input('role', '');
        $roleGuards = ['admin', 'guru', 'siswa'];

        $guard = in_array($requestedRole, $roleGuards, true) ? $requestedRole : null;
        $user = null;

        if ($guard !== null) {
            try {
                $user = Auth::guard($guard)->user();
            } catch (\Throwable $e) {
            }
        }

        if ($guard === null) {
            $user = Auth::user();
            $guard = $user?->role;
        }

        $guard ??= 'web';

        $roleToken = $request->session()->get("jwt_token_{$guard}");
        $legacyToken = $request->session()->get('jwt_token');

        $tokens = [];
        if (is_string($roleToken) && $roleToken !== '') {
            $tokens[] = $roleToken;
        }

        $ownsLegacyToken = is_string($legacyToken)
            && $legacyToken !== ''
            && in_array($legacyToken, $tokens, true);

        foreach (array_unique($tokens) as $token) {
            try {
                JWTAuth::setToken($token)->invalidate();
            } catch (JWTException $e) {
                // Token mungkin sudah tidak valid atau sudah masuk blacklist.
            }
        }

        if ($user) {
            app(ActivityLogger::class)->record(ActivityLog::TIPE_AUTH, 'Keluar dari sistem.', $user);
        }

        // Keluarkan hanya guard milik role yang sedang logout. Guard role lain
        // pada sesi browser yang sama tetap utuh.
        try {
            Auth::guard($guard)->logout();
        } catch (\Throwable $e) {
        }

        Auth::forgetGuards();

        // Guard `web` hanya cerminan login terakhir. Hapus bila memang berisi
        // user yang sama, tetapi jangan sentuh bila berisi role lain.
        try {
            $webUser = Auth::guard('web')->user();

            if ($user && $webUser && $webUser->getAuthIdentifier() === $user->getAuthIdentifier()) {
                Auth::guard('web')->logout();
                Auth::forgetGuards();
            }
        } catch (\Throwable $e) {
        }

        foreach (array_keys($request->session()->all()) as $key) {
            if (str_starts_with($key, "login_{$guard}_") || str_starts_with($key, "remember_{$guard}_")) {
                $request->session()->forget($key);
            }
        }

        $request->session()->forget("jwt_token_{$guard}");

        if ($ownsLegacyToken) {
            $request->session()->forget('jwt_token');
        }

        $request->session()->forget([
            'login.lock_key',
            'login.attempt_key',
            'login.role',
        ]);

        $loggedOutRole = in_array($guard, $roleGuards, true) ? $guard : null;
        $redirectUrl = $guard === 'admin' ? route('admin.login') : route('login');
        $pesan = 'Berhasil keluar dari akun.';

        if ($request->expectsJson()) {
            return response()->json([
                'logged_out' => true,
                'logged_out_role' => $loggedOutRole,
                'message' => $pesan,
                'redirect' => $redirectUrl,
            ]);
        }

        return redirect()->to($redirectUrl)
            ->with('logged_out', true)
            ->with('logged_out_role', $loggedOutRole)
            ->with('success', $pesan);
    }

    /**
     * Samakan nama key error dengan kolom yang dipakai frontend per role
     * (identitas aktif hanya punya satu field: email / nip / nis).
     *
     * @param  array<string, array<int, string>>  $errors
     * @return array<string, array<int, string>>
     */
    protected function relabelErrors(array $errors, string $role): array
    {
        $field = LoginIdentifier::field($role);
        $relabeled = [];

        foreach ($errors as $key => $messages) {
            $target = in_array($key, ['role', 'password'], true) ? $key : $field;
            $relabeled[$target] = $messages;
        }

        return $relabeled;
    }

    protected function sendLoginFailed(array $errors, Request $request, ?int $attempts = null)
    {
        if ($request->expectsJson()) {
            $normalized = [];

            foreach ($errors as $key => $messages) {
                $normalized[$key] = is_array($messages) ? array_values($messages) : [$messages];
            }

            $firstMessage = reset($normalized);
            $firstMessage = is_array($firstMessage) ? reset($firstMessage) : $firstMessage;

            $response = [
                'status' => 'error',
                'message' => is_string($firstMessage) && $firstMessage !== ''
                    ? $firstMessage
                    : 'Login gagal.',
                'errors' => $normalized,
            ];

            if ($attempts !== null) {
                $response['data'] = [
                    'attempts' => $attempts,
                    'threshold' => LoginLockout::THRESHOLD,
                ];
            }

            return response()->json($response, 422);
        }

        throw ValidationException::withMessages($errors);
    }

    /**
     * Respons ketika login terkunci (setelah percobaan gagal atau masih dalam masa lockout).
     * Selalu disertai retry_after (detik) yang dihitung server untuk countdown di frontend.
     */
    protected function sendLocked(string $message, string $field, string $lockKey, int $retryAfter, Request $request)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'data' => [
                    'field' => $field,
                    'lock_key' => $lockKey,
                    'attempts' => LoginLockout::attempts($lockKey),
                    'threshold' => LoginLockout::THRESHOLD,
                    'retry_after' => $retryAfter,
                ],
            ], 429);
        }

        throw ValidationException::withMessages([$field => $message]);
    }
}
