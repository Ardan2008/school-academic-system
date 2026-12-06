<?php

namespace App\Support;

use App\Models\LoginAttempt;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Penanganan percobaan login dan lockout bertahap.
 *
 * Setiap masa pembatasan yang selesai memberikan 5 kesempatan baru. Kegagalan
 * ke-6 pada siklus tersebut memicu lockout 30 detik; setelah lockout berakhir,
 * kegagalan ke-12 memicu 60 detik, dan seterusnya mengikuti DURATIONS.
 * Seluruh validasi dan perhitungan lockout dilakukan di server sehingga tidak
 * bisa dilewati hanya dengan refresh halaman atau manipulasi frontend.
 */
class LoginLockout
{
    /**
     * Jumlah kesempatan login pada setiap masa pembatasan.
     */
    public const THRESHOLD = 5;

    /**
     * satu siklus = 5 kesempatan + 1 kegagalan pemicu lockout.
     */
    public const CYCLE_SIZE = self::THRESHOLD + 1;

    /**
     * Durasi lockout (detik) untuk tingkat pembatasan ke-1 sampai ke-5.
     * Urut: 30s, 60s, 2 menit, 5 menit, 10 menit.
     */
    public const DURATIONS = [30, 60, 120, 300, 600];

    /**
     * Durasi dasar untuk tingkat pembatasan ke-6 ke atas (terus berlipat).
     */
    public const BASE_DURATION = 600;

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Jumlah percobaan gagal yang tercatat.
     */
    public static function attempts(string $email): int
    {
        $record = LoginAttempt::where('email', static::normalizeEmail($email))->first();

        return $record ? (int) $record->attempts : 0;
    }

    /**
     * Sisa waktu lockout dalam detik, atau null bila tidak sedang terkunci.
     */
    public static function remaining(string $email): ?int
    {
        $record = LoginAttempt::where('email', static::normalizeEmail($email))->first();

        if (! $record || ! $record->locked_until || $record->locked_until <= now()) {
            return null;
        }

        return (int) ceil($record->locked_until->diffInSeconds(now(), true));
    }

    public static function isLocked(string $email): bool
    {
        return static::remaining($email) !== null;
    }

    /**
     * Urutan kegagalan dalam siklus berjalan (1 sampai THRESHOLD, lalu 0).
     */
    public static function attemptInCycle(int $attempts): int
    {
        return $attempts % static::CYCLE_SIZE;
    }

    /**
     * Tingkat pembatasan: 0 untuk 30 detik, 1 untuk 60 detik, dan seterusnya.
     */
    public static function lockoutLevel(int $attempts): int
    {
        return max(0, intdiv($attempts, static::CYCLE_SIZE) - 1);
    }

    /**
     * Catat satu percobaan login yang gagal.
     *
     * Lima kegagalan pertama pada setiap siklus hanya menaikkan hitungan.
     * Kegagalan ke-6 pada siklus itu memicu lockout dengan durasi bertahap.
     * Saat masih dalam masa lockout, hitungan tidak dinaikkan.
     *
     * @return array{attempts: int, retry_after: int|null}
     */
    public static function recordFailure(string $email): array
    {
        $email = static::normalizeEmail($email);

        return DB::transaction(function () use ($email): array {
            try {
                LoginAttempt::firstOrCreate(['email' => $email], ['attempts' => 0]);
            } catch (QueryException $e) {
                if (! LoginAttempt::where('email', $email)->exists()) {
                    throw $e;
                }
            }

            $record = LoginAttempt::where('email', $email)->lockForUpdate()->firstOrFail();

            // Masih dalam masa lockout -> tidak menambah hitungan.
            if ($record->locked_until && $record->locked_until > now()) {
                return [
                    'attempts' => (int) $record->attempts,
                    'retry_after' => (int) ceil($record->locked_until->diffInSeconds(now(), true)),
                ];
            }

            $record->attempts = (int) $record->attempts + 1;
            $duration = static::attemptInCycle((int) $record->attempts) === 0
                ? static::durationFor((int) $record->attempts)
                : null;
            $record->locked_until = $duration ? now()->addSeconds($duration) : null;
            $record->save();

            return [
                'attempts' => (int) $record->attempts,
                'retry_after' => $duration,
            ];
        });
    }

    /**
     * Durasi lockout (detik) untuk kegagalan pemicu pada setiap siklus.
     * Ke-6=30s, ke-12=60s, ke-18=2m, ke-24=5m, ke-30=10m, ke-36=20m, lalu berlipat dua.
     */
    public static function durationFor(int $attempts): int
    {
        $index = static::lockoutLevel($attempts);
        $baseCount = count(static::DURATIONS);

        if ($index < $baseCount) {
            return static::DURATIONS[$index];
        }

        return static::BASE_DURATION * (2 ** ($index - $baseCount + 1));
    }

    /**
     * Hapus seluruh catatan percobaan saat login berhasil.
     */
    public static function reset(string $email): void
    {
        LoginAttempt::where('email', static::normalizeEmail($email))->delete();
    }
}
