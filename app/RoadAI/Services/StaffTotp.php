<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StaffTotp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function enroll(int $userId, bool $rotate): ?string
    {
        return DB::transaction(function () use ($userId, $rotate) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            if (DB::table('ra_staff_totp')->where('user_id', $userId)->exists() && ! $rotate) {
                return null;
            }
            $secret = '';
            for ($i = 0; $i < 32; $i++) {
                $secret .= self::ALPHABET[random_int(0, 31)];
            }
            DB::table('ra_staff_totp')->updateOrInsert(['user_id' => $userId], [
                'secret' => Crypt::encryptString($secret), 'last_counter' => null,
                'version' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            StaffAudit::record('totp_enrolled', 'user', $userId);

            return $secret;
        });
    }

    public static function code(string $secret, int $counter): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }
        $hash = hash_hmac('sha1', pack('N2', intdiv($counter, 4294967296), $counter % 4294967296), $key, true);
        $offset = ord($hash[19]) & 15;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function verify(int $userId, string $code): ?string
    {
        if (! preg_match('/^\d{6}$/D', $code)) {
            return null;
        }
        return DB::transaction(function () use ($userId, $code) {
            $row = DB::table('ra_staff_totp')->where('user_id', $userId)->lockForUpdate()->first();
            if (! $row) {
                return null;
            }
            $counter = intdiv(now()->timestamp, 30);
            $secret = Crypt::decryptString($row->secret);
            foreach ([$counter, $counter - 1, $counter + 1] as $candidate) {
                if (($row->last_counter === null || $candidate > $row->last_counter) && hash_equals(self::code($secret, $candidate), $code)) {
                    DB::table('ra_staff_totp')->where('user_id', $userId)->update(['last_counter' => $candidate, 'updated_at' => now()]);
                    return $row->version;
                }
            }

            return null;
        });
    }

    public static function authorized(int $userId): bool
    {
        if (! config('roadai.staff_totp') && session()->has('staff_password_at')) {
            $age = now()->timestamp - (int) session('staff_password_at');

            return (int) session('staff_id') === $userId && $age >= 0 && $age <= 28800;
        }

        $version = session('staff_version');
        $age = now()->timestamp - (int) session('staff_2fa_at', 0);

        return (int) session('staff_id') === $userId && is_string($version)
            && $age >= 0 && $age <= 28800
            && DB::table('ra_staff_totp')->where('user_id', $userId)->where('version', $version)->exists();
    }
}
