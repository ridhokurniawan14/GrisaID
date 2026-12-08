<?php

namespace App\Support;

use App\Models\GateDuty;
use App\Models\User;

/**
 * Siapa yang boleh memindai/mencatat absen gerbang:
 *  - staf: selalu;
 *  - akun petugas gerbang: selalu, KECUALI punya penugasan piket (maka hanya saat bertugas);
 *  - siswa / guru: hanya saat punya penugasan piket yang aktif hari ini.
 */
final class GateAccess
{
    /** Penugasan yang aktif hari ini (null bila tidak ada). */
    public static function activeDuty(User $user): ?GateDuty
    {
        return GateDuty::query()->where('user_id', $user->id)->get()->first(fn (GateDuty $d): bool => $d->status() === 'active');
    }

    public static function allows(User $user): bool
    {
        if ($user->account_type === 'staff') {
            return true;
        }

        if ($user->account_type === 'gate' && ! GateDuty::query()->where('user_id', $user->id)->exists()) {
            return true;
        }

        return self::activeDuty($user) !== null;
    }
}
