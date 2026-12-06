@extends('layouts.auth')

@section('title', 'Login Admin - SASKANSA')

@php
    $identifierError = $identifierError ?? null;
    $passwordError = $passwordError ?? null;
@endphp

@section('content')

<div class="h-dvh w-full overflow-hidden bg-slate-50 text-slate-900">

    <div class="flex h-dvh items-center justify-center px-4 py-4 sm:px-6 sm:py-6 overflow-y-auto">

        <div
            class="grid w-full max-w-4xl max-h-full overflow-y-auto rounded-2xl bg-white
                   shadow-xl ring-1 ring-slate-100 sm:rounded-3xl lg:grid-cols-2"
        >

            {{-- Panel Form --}}
            <div class="relative flex flex-col justify-center px-6 pb-6 pt-10 sm:px-10 sm:py-8">

                <a
                    href="{{ route('login') }}"
                    id="back-btn"
                    data-loading-back
                    data-loading-text="Kembali..."
                    class="absolute left-3 top-3 rounded-full p-2.5 text-slate-400
                           transition hover:bg-slate-50 hover:text-blue-600
                           focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-500
                           sm:left-5 sm:top-5"
                    aria-label="Kembali"
                >
                    <x-lucide-arrow-left class="h-5 w-5" />
                </a>

                <div class="mx-auto w-full max-w-sm">

                    <div class="mb-4 text-center">
                        <div class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                            <x-lucide-shield-check class="h-6 w-6" />
                        </div>

                        <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3 py-1 text-[11px] font-semibold uppercase tracking-wide text-blue-700">
                            <x-lucide-lock-keyhole class="h-3.5 w-3.5" />
                            Akses Khusus
                        </span>

                        <h1 class="mt-2 text-lg font-bold tracking-tight text-slate-900">
                            Masuk Administrator
                        </h1>

                        <p class="mt-1 text-sm font-semibold text-blue-600">
                            Sistem Akademik SASKANSA
                        </p>

                        <p class="mt-2 text-xs leading-relaxed text-slate-400">
                            Gunakan email dan password akun administrator untuk mengelola sistem.
                        </p>
                    </div>

                    <form
                        id="admin-login-form"
                        action="{{ route('admin.login.store') }}"
                        method="POST"
                        class="space-y-4"
                        novalidate
                    >
                        @csrf

                        <div>
                            <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-800">
                                Email
                            </label>

                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                    <x-lucide-mail class="h-4.5 w-4.5" />
                                </span>

                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    value="{{ old('email') }}"
                                    placeholder="Masukkan email admin"
                                    maxlength="120"
                                    required
                                    autofocus
                                    autocomplete="username"
                                    class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-10 pr-4
                                           text-base text-slate-900 outline-none transition
                                           placeholder:text-slate-400
                                           focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10
                                           sm:text-sm"
                                >
                            </div>

                            <p data-identifier-error class="mt-2 hidden text-xs text-red-500"></p>
                        </div>

                        <div>
                            <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-800">
                                Password
                            </label>

                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                    <x-lucide-lock class="h-4.5 w-4.5" />
                                </span>

                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    placeholder="Masukkan password anda"
                                    required
                                    autocomplete="current-password"
                                    class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-10 pr-10
                                           text-base text-slate-900 outline-none transition
                                           placeholder:text-slate-400
                                           focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10
                                           sm:text-sm"
                                >
                                <button
                                    type="button"
                                    id="toggle-password"
                                    aria-label="Tampilkan password"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-primary-60"
                                >
                                    <x-lucide-eye class="toggle-eye-show h-5 w-5" />
                                    <x-lucide-eye-off class="toggle-eye-hide hidden h-5 w-5" />
                                </button>
                            </div>

                            <p data-password-error class="mt-2 hidden text-xs text-red-500"></p>
                        </div>

                        <div
                            id="attempt-warning"
                            class="hidden rounded-xl border border-amber-200 bg-amber-50 p-3"
                        >
                            <div class="flex items-start gap-2.5">
                                <span class="mt-0.5 shrink-0 text-amber-600">
                                    <x-lucide-alert-triangle class="h-4 w-4" />
                                </span>
                                <p class="text-xs leading-relaxed text-amber-700" data-attempt-message></p>
                            </div>
                        </div>

                        <div
                            id="lockout-banner"
                            class="hidden rounded-xl border border-red-200 bg-red-50 p-4"
                        >
                            <div class="flex items-center gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600">
                                    <x-lucide-shield-alert class="h-4.5 w-4.5" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-semibold text-red-700 sm:text-sm">
                                        Terlalu banyak percobaan login
                                    </p>
                                    <p class="mt-0.5 text-xs text-red-500">
                                        Akun sementara dikunci. Coba lagi dalam
                                        <span data-lockout-time class="font-mono font-semibold text-red-700">--:--</span>.
                                    </p>
                                </div>
                            </div>
                            <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-red-100">
                                <div
                                    data-lockout-bar
                                    class="h-full w-0 rounded-full bg-red-500 transition-[width] duration-1000 ease-linear"
                                ></div>
                            </div>
                        </div>

                        <div id="initial-lock" class="hidden" data-lock="{{ json_encode($lock ?? null) }}"></div>

                        <div class="min-w-0 overflow-x-auto" data-recaptcha-box>
                            <div class="g-recaptcha" data-sitekey="{{ config('services.recaptcha.site_key') }}" data-theme="light" data-size="normal"></div>
                            <p data-recaptcha-error class="mt-2 hidden text-xs text-red-500"></p>
                        </div>

                        <button
                            type="submit"
                            id="submit-btn"
                            class="flex w-full items-center justify-center gap-2 rounded-2xl bg-blue-700 px-4 py-3
                                   text-sm font-semibold text-white shadow-lg shadow-blue-600/25 transition
                                   hover:bg-blue-800 focus-visible:outline-2
                                   focus-visible:outline-offset-2 focus-visible:outline-blue-700
                                   active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-70"
                        >
                            <x-lucide-log-in class="h-4 w-4" />
                            Masuk
                        </button>

                    </form>

                </div>
            </div>

            {{-- Panel Samping --}}
            <div class="relative hidden overflow-hidden bg-slate-900 lg:block">
                <div class="absolute inset-0 bg-gradient-to-br from-blue-700 via-slate-900 to-slate-950"></div>
                <div class="absolute -right-24 -top-24 h-72 w-72 rounded-full bg-blue-500/20 blur-3xl"></div>
                <div class="absolute -bottom-24 -left-20 h-72 w-72 rounded-full bg-sky-400/10 blur-3xl"></div>

                <div class="relative flex h-full flex-col justify-between p-10 text-white">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/20">
                            <x-lucide-shield-check class="h-5 w-5" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold">SASKANSA</p>
                            <p class="text-xs text-blue-100/70">Administrator Portal</p>
                        </div>
                    </div>

                    <div>
                        <h2 class="text-2xl font-semibold leading-snug">
                            Kendali penuh atas sistem akademik sekolah.
                        </h2>
                        <p class="mt-3 text-sm leading-relaxed text-blue-100/80">
                            Kelola akun, jadwal, dan laporan akademik dari satu tempat yang aman.
                        </p>
                    </div>

                    <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur-sm">
                        <p class="text-xs leading-relaxed text-blue-100/80">
                            Halaman ini hanya untuk administrator. Percobaan akses dicatat dan dibatasi otomatis.
                        </p>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<div
    id="confirm-modal"
    data-open="false"
    aria-hidden="true"
    inert
    class="auth-modal fixed inset-0 z-70 flex items-center justify-center p-4"
>
    <div data-modal-backdrop class="auth-modal-backdrop absolute inset-0 bg-slate-900/50 backdrop-blur-sm"></div>

    <div
        data-modal-panel
        role="dialog"
        aria-modal="true"
        class="auth-modal-panel relative z-10 w-full max-w-sm rounded-2xl bg-white p-5 text-center shadow-2xl sm:p-6"
    >
        <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-blue-50 text-blue-600">
            <x-lucide-log-in class="h-5 w-5" />
        </div>

        <h3 class="text-base font-semibold text-slate-900">Yakin ingin masuk?</h3>
        <p class="mt-1.5 text-sm text-slate-500">
            Pastikan email dan password yang kamu masukkan sudah benar sebelum melanjutkan.
        </p>

        <div class="mt-6 flex gap-3">
            <button
                type="button"
                data-confirm-no
                data-key-nav
                class="flex-1 rounded-xl border border-slate-200 bg-white py-3 text-sm font-medium
                       text-slate-600 transition hover:bg-slate-50
                       focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-400
                       sm:py-2.5"
            >
                Tidak
            </button>
            <button
                type="button"
                data-confirm-yes
                data-key-nav
                class="flex-1 rounded-xl bg-blue-600 py-3 text-sm font-semibold
                       text-white transition hover:bg-blue-700
                       focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700
                       sm:py-2.5"
            >
                Ya, Masuk
            </button>
        </div>

        <p class="mt-3 text-center text-[11px] text-slate-400">
            Gunakan <kbd class="rounded border border-slate-200 bg-slate-50 px-1 font-mono text-[10px] text-slate-500">←</kbd><kbd class="rounded border border-slate-200 bg-slate-50 px-1 font-mono text-[10px] text-slate-500">→</kbd> untuk memilih, <kbd class="rounded border border-slate-200 bg-slate-50 px-1 font-mono text-[10px] text-slate-500">Enter</kbd> untuk konfirmasi, <kbd class="rounded border border-slate-200 bg-slate-50 px-1 font-mono text-[10px] text-slate-500">Esc</kbd> untuk membatalkan.
        </p>
    </div>
</div>

<style>
    .auth-modal {
        opacity: 0;
        pointer-events: none;
        transition: opacity .3s ease;
    }

    .auth-modal[data-open="true"] {
        opacity: 1;
        pointer-events: auto;
    }

    .auth-modal-backdrop {
        opacity: 0;
        transition: opacity .3s ease;
    }

    .auth-modal[data-open="true"] .auth-modal-backdrop {
        opacity: 1;
    }

    .auth-modal-panel {
        opacity: 0;
        transform: translateY(20px) scale(.97);
        transition: opacity .3s cubic-bezier(.22,1,.36,1), transform .3s cubic-bezier(.22,1,.36,1);
    }

    .auth-modal[data-open="true"] .auth-modal-panel {
        opacity: 1;
        transform: translateY(0) scale(1);
    }

    .auth-modal [data-key-nav] {
        transition: outline-color .2s ease, box-shadow .2s ease, background-color .2s ease;
    }

    .auth-modal [data-key-nav].auth-key-selected {
        outline: 2px solid #2563eb;
        outline-offset: 2px;
        box-shadow: 0 8px 20px -12px rgba(37, 99, 235, .7);
    }

    @media (prefers-reduced-motion: reduce) {
        .auth-modal, .auth-modal-backdrop, .auth-modal-panel {
            transition: none;
        }
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const form          = document.getElementById('admin-login-form');
        const emailEl       = document.getElementById('email');
        const passwordEl    = document.getElementById('password');
        const passwordBtn   = document.getElementById('toggle-password');
        const identifierErr = form.querySelector('[data-identifier-error]');
        const passwordErr   = form.querySelector('[data-password-error]');
        const loading       = document.getElementById('site-loading');
        const submitBtn     = document.getElementById('submit-btn');
        const confirmModal  = document.getElementById('confirm-modal');
        const confirmYes    = confirmModal.querySelector('[data-confirm-yes]');
        const confirmNo     = confirmModal.querySelector('[data-confirm-no]');
        const lockoutBanner = document.getElementById('lockout-banner');
        const lockoutTimeEl = form.querySelector('[data-lockout-time]');
        const lockoutBar    = form.querySelector('[data-lockout-bar]');
        const attemptWarning = document.getElementById('attempt-warning');
        const attemptMessage = attemptWarning.querySelector('[data-attempt-message]');
        const initialLockData = document.getElementById('initial-lock');
        const threshold     = @json(\App\Support\LoginLockout::THRESHOLD);
        const cycleSize = threshold + 1;
        const initialAttempts = @json($attempts ?? 0);

        const lock = { active: false, total: 0, remaining: 0, timerId: null };
        let authInFlight = false;

        const setFieldError = (input, errorEl, message) => {
            if (message) {
                errorEl.textContent = message;
                errorEl.classList.remove('hidden');
                input.classList.add('border-red-400', 'ring-4', 'ring-red-500/10');
            } else {
                errorEl.textContent = '';
                errorEl.classList.add('hidden');
                input.classList.remove('border-red-400', 'ring-4', 'ring-red-500/10');
            }
        };

        const renderAttemptWarning = (attempts) => {
            const count = Math.max(0, Math.round(Number(attempts) || 0));
            const inCycle = count % cycleSize;

            if (inCycle !== threshold) {
                attemptWarning.classList.add('hidden');
                return;
            }

            attemptMessage.textContent =
                `Percobaan login ke-${inCycle} dari ${threshold}. Percobaan berikutnya akan mengunci akun sementara.`;
            attemptWarning.classList.remove('hidden');
        };

        const formatLockoutTime = (seconds) => {
            const h = Math.floor(seconds / 3600);
            const m = Math.floor((seconds % 3600) / 60);
            const s = seconds % 60;
            return h > 0
                ? `${h}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
                : `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        };

        const renderLockout = () => {
            lockoutTimeEl.textContent = formatLockoutTime(Math.max(0, Math.ceil(lock.remaining)));
            const pct = lock.total > 0
                ? Math.min(100, Math.max(0, ((lock.total - lock.remaining) / lock.total) * 100))
                : 0;
            lockoutBar.style.width = `${pct}%`;
        };

        const setLocked = (remaining) => {
            lock.active = true;
            lock.total = Math.max(1, Math.round(Number(remaining) || 1));
            lock.remaining = lock.total;
            submitBtn.disabled = true;
            attemptWarning.classList.add('hidden');

            if (lock.timerId) clearInterval(lock.timerId);

            lockoutBanner.classList.remove('hidden');
            renderLockout();

            lock.timerId = setInterval(() => {
                lock.remaining -= 1;
                if (lock.remaining <= 0) {
                    clearInterval(lock.timerId);
                    lock.timerId = null;
                    lock.active = false;
                    submitBtn.disabled = false;
                    lockoutBanner.classList.add('hidden');
                    lockoutBar.style.width = '0%';
                } else {
                    renderLockout();
                }
            }, 1000);
        };

        passwordBtn.addEventListener('click', () => {
            const show = passwordEl.type === 'password';
            passwordEl.type = show ? 'text' : 'password';
            passwordBtn.querySelector('.toggle-eye-show').classList.toggle('hidden', show);
            passwordBtn.querySelector('.toggle-eye-hide').classList.toggle('hidden', !show);
            passwordBtn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
        });

        const applyServerErrors = (errors = {}) => {
            const pick = (key) => (Array.isArray(errors[key]) ? errors[key][0] : errors[key]);
            const emailMessage = pick('email') || pick('role');

            if (emailMessage) setFieldError(emailEl, identifierErr, emailMessage);
            if (pick('password')) setFieldError(passwordEl, passwordErr, pick('password'));
        };

        applyServerErrors({
            email: @json($identifierError),
            password: @json($passwordError),
        });
        renderAttemptWarning(initialAttempts);

        try {
            const initialLock = JSON.parse(initialLockData.dataset.lock || 'null');
            if (initialLock && initialLock.retry_after) {
                setLocked(initialLock.retry_after);
            }
        } catch (e) {
        }

        const openModal = (modal) => {
            modal.removeAttribute('inert');
            modal.setAttribute('aria-hidden', 'false');
            requestAnimationFrame(() => { modal.dataset.open = 'true'; });
        };

        const closeModal = (modal) => {
            modal.dataset.open = 'false';
            modal.setAttribute('aria-hidden', 'true');
            const finish = () => modal.setAttribute('inert', '');
            modal.addEventListener('transitionend', finish, { once: true });
            setTimeout(finish, 400);
        };

        emailEl.addEventListener('input', () => {
            if (!identifierErr.classList.contains('hidden')) setFieldError(emailEl, identifierErr, null);
        });
        passwordEl.addEventListener('input', () => {
            if (!passwordErr.classList.contains('hidden')) setFieldError(passwordEl, passwordErr, null);
        });

        const validate = () => {
            let valid = true;
            const email = emailEl.value.trim();

            if (!email) {
                setFieldError(emailEl, identifierErr, 'Email admin wajib diisi.');
                valid = false;
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                setFieldError(emailEl, identifierErr, 'Masukkan alamat email yang valid.');
                valid = false;
            } else {
                setFieldError(emailEl, identifierErr, null);
            }

            if (!passwordEl.value) {
                setFieldError(passwordEl, passwordErr, 'Password wajib diisi.');
                valid = false;
            } else {
                setFieldError(passwordEl, passwordErr, null);
            }

            return valid;
        };

        const navButtons = [confirmNo, confirmYes];
        let navIndex = 1;
        let confirmBusy = false;

        const setNavIndex = (index, moveFocus = true) => {
            navIndex = index;
            navButtons.forEach((btn, i) => {
                btn.classList.toggle('auth-key-selected', i === index);
            });
            if (moveFocus) {
                navButtons[index].focus();
            }
        };

        document.addEventListener('keydown', (event) => {
            if (confirmModal.dataset.open !== 'true') {
                return;
            }

            if (['ArrowLeft', 'ArrowRight'].includes(event.key)) {
                event.preventDefault();
                setNavIndex(navIndex === 0 ? 1 : 0);
                return;
            }

            if (event.key === 'Enter') {
                event.preventDefault();
                navButtons[navIndex].click();
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                if (!confirmBusy && !authInFlight) {
                    closeModal(confirmModal);
                    passwordEl.focus();
                }
            }
        });

        confirmNo.addEventListener('click', () => {
            if (confirmBusy || authInFlight) {
                return;
            }

            closeModal(confirmModal);
            passwordEl.focus();
        });

        confirmModal.querySelector('[data-modal-backdrop]').addEventListener('click', () => {
            if (confirmBusy || authInFlight) {
                return;
            }

            closeModal(confirmModal);
        });

        confirmYes.addEventListener('click', () => {
            if (confirmBusy || authInFlight) {
                return;
            }

            confirmBusy = true;
            closeModal(confirmModal);
            submitBtn.disabled = true;
            loading.querySelector('[data-loading-text]').textContent = 'Memverifikasi kredensial...';
            loading.dataset.open = 'true';

            setTimeout(() => {
                submitLogin();
                confirmBusy = false;
            }, 350);
        });

        const submitLogin = async () => {
            if (authInFlight) {
                return;
            }

            authInFlight = true;
            const csrf = form.querySelector('input[name="_token"]')?.value || '';

            loading.querySelector('[data-loading-text]').textContent = 'Memverifikasi kredensial...';
            submitBtn.disabled = true;

            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                });
                const data = await res.json().catch(() => null);

                loading.dataset.open = 'false';

                if (res.status === 429 || data?.data?.retry_after) {
                    window.grecaptcha?.reset(0);
                    applyServerErrors(data?.errors);
                    const retryAfter = Number(data?.data?.retry_after)
                        || Number(res.headers.get('Retry-After'))
                        || 30;
                    setLocked(retryAfter);
                    return;
                }

                if (!data || data.status !== 'success') {
                    applyServerErrors(data?.errors);
                    renderAttemptWarning(data?.data?.attempts || 0);
                    window.grecaptcha?.reset(0);
                    Swal.fire({
                        icon: 'error',
                        title: 'Login Gagal',
                        text: data?.message || 'Terjadi kesalahan. Silakan coba lagi.',
                        confirmButtonText: 'Coba Lagi',
                    });
                    return;
                }

                localStorage.setItem('jwt_token_admin', data.data.token);
                localStorage.setItem('jwt_token', data.data.token);
                attemptWarning.classList.add('hidden');

                await Swal.fire({
                    icon: 'success',
                    saskansaTungguToast: true,
                    title: 'Login Berhasil!',
                    text: 'Selamat datang kembali di SASKANSA.',
                    showConfirmButton: false,
                    timer: 1600,
                    timerProgressBar: true,
                    allowOutsideClick: false,
                });

                window.location.href = data.data.redirect;
            } catch (e) {
                window.grecaptcha?.reset(0);
                loading.dataset.open = 'false';
                Swal.fire({
                    icon: 'error',
                    title: 'Login Gagal',
                    text: 'Tidak dapat terhubung ke server. Silakan coba lagi.',
                    confirmButtonText: 'Coba Lagi',
                });
            } finally {
                authInFlight = false;
                if (!lock.active) {
                    submitBtn.disabled = false;
                }
            }
        };

        form.querySelector('.g-recaptcha').dataset.widgetId = '0';
        form.addEventListener('submit', (event) => {
            event.preventDefault();

            if (!window.grecaptcha?.getResponse(0)) {
                const error = form.querySelector('[data-recaptcha-error]');
                error.textContent = 'Silakan selesaikan verifikasi keamanan terlebih dahulu.';
                error.classList.remove('hidden');
                return;
            }
            form.querySelector('[data-recaptcha-error]')?.classList.add('hidden');

            if (lock.active || authInFlight || confirmBusy || confirmModal.dataset.open === 'true') {
                return;
            }

            if (!validate()) {
                return;
            }

            setNavIndex(1, false);
            openModal(confirmModal);
            setTimeout(() => confirmYes.focus(), 50);
        });
    });
</script>

@if (session('logged_out'))
    <script>
        try {
            const role = @json(session('logged_out_role'));

            if (role) {
                const roleKey = 'jwt_token_' + role;
                const roleToken = localStorage.getItem(roleKey);

                if (roleToken !== null && roleToken === localStorage.getItem('jwt_token')) {
                    localStorage.removeItem('jwt_token');
                }

                localStorage.removeItem(roleKey);
                sessionStorage.removeItem(roleKey);
            } else {
                localStorage.removeItem('jwt_token');
                sessionStorage.removeItem('jwt_token');
            }
        } catch (e) {
        }
    </script>
@endif

<script src="https://www.google.com/recaptcha/api.js?hl=id" async defer></script>

@endsection
