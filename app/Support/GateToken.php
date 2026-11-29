<?php

namespace App\Support;

use App\Models\Student;

/**
 * Token QR absensi yang berganti cepat: "GK1.{uuid siswa}.{kedaluwarsa}.{tanda tangan}".
 * Ditandatangani HMAC dengan APP_KEY, berlaku singkat sehingga tangkapan layar tidak berguna.
 */
class GateToken
{
    public const TTL = 45; // detik

    public static function make(Student $student): array
    {
        $exp = time() + self::TTL;
        $payload = $student->uuid.'.'.$exp;

        return ['token' => 'GK1.'.$payload.'.'.self::sign($payload), 'ttl' => self::TTL];
    }

    /** @return string|null UUID siswa bila token sah dan belum kedaluwarsa */
    public static function verify(string $token): ?string
    {
        $p = explode('.', trim($token));
        if (count($p) !== 4 || $p[0] !== 'GK1' || ! ctype_digit($p[2])) {
            return null;
        }
        if (! hash_equals(self::sign($p[1].'.'.$p[2]), $p[3])) {
            return null;
        }
        if ((int) $p[2] < time() - 5) { // toleransi jam 5 detik
            return null;
        }

        return $p[1];
    }

    private static function sign(string $payload): string
    {
        $raw = hash_hmac('sha256', 'gk1|'.$payload, (string) config('app.key'), true);

        return substr(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 0, 22);
    }
}
