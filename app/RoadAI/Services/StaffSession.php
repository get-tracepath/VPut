<?php

namespace App\RoadAI\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StaffSession
{
    public const KEYS = ['staff_id', 'staff_version', 'staff_2fa_at', 'staff_login_at', 'staff_login_id', 'staff_binding'];

    public static function start(User $user, ?string $version): void
    {
        session()->forget(self::KEYS);
        session()->regenerate();
        $login = StaffAudit::record('login', 'user', $user->id);
        session()->put('staff_id', $user->id);
        if ($version !== null) {
            session()->put(['staff_version' => $version, 'staff_2fa_at' => now()->timestamp]);

            return;
        }
        session()->put([
            'staff_login_at' => now()->timestamp,
            'staff_login_id' => $login,
            'staff_binding' => self::binding($user),
        ]);
    }

    public static function authorized(User $user): bool
    {
        if (config('roadai.staff_totp') || session()->has('staff_version')) {
            return StaffTotp::authorized((int) $user->id);
        }

        $age = now()->timestamp - (int) session('staff_login_at', 0);
        return (int) session('staff_id') === (int) $user->id && $age >= 0 && $age <= 28800
            && hash_equals(self::binding($user), (string) session('staff_binding'))
            && ! DB::table('ra_staff_audit')->where('id', '>', session('staff_login_id', 0))
                ->where('target_type', 'user')->where('target_id', $user->id)
                ->whereIn('action', ['access_changed', 'role_changed'])->exists();
    }

    private static function binding(User $user): string
    {
        return hash_hmac('sha256', $user->getAuthPassword(), config('app.key'));
    }
}
