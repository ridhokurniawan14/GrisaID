<?php

namespace App\Support;

use App\Models\User;
use Filament\Facades\Filament;

/** Pemeriksaan hak akses panel berdasarkan label menu (config/rbac.php). */
final class Rbac
{
    public static function isSuper(?User $user): bool
    {
        return $user !== null && method_exists($user, 'hasRole') && $user->hasRole((string) config('rbac.superadmin', 'superadmin'));
    }

    public static function can(?User $user, string $permission): bool
    {
        if (! $user) {
            return false;
        }

        if (self::isSuper($user)) {
            return true;
        }

        try {
            return $user->hasPermissionTo($permission);
        } catch (\Throwable) {
            return false; // hak akses belum dibuat (seeder belum dijalankan)
        }
    }

    public static function allowsLabel(?User $user, string $label): bool
    {
        if (in_array($label, (array) config('rbac.free', []), true)) {
            return true;
        }

        $perm = config('rbac.labels.'.$label);

        return $perm ? self::can($user, $perm) : self::isSuper($user);
    }

    /** @return array<string, string> path URL menu => label menu, urut dari yang terpanjang */
    public static function pathMap(): array
    {
        static $map = null;

        if ($map !== null) {
            return $map;
        }

        $panel = Filament::getCurrentOrDefaultPanel();
        $map = [];

        foreach ([...$panel->getResources(), ...$panel->getPages()] as $class) {
            if (method_exists($class, 'shouldRegisterNavigation') && ! $class::shouldRegisterNavigation()) {
                continue;
            }

            foreach ($class::getNavigationItems() as $item) {
                $path = rtrim((string) parse_url((string) $item->getUrl(), PHP_URL_PATH), '/');
                if ($path !== '') {
                    $map[$path] = (string) $item->getLabel();
                }
            }
        }

        uksort($map, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $map;
    }

    public static function allowsPath(?User $user, string $requestPath): bool
    {
        $requestPath = '/'.trim($requestPath, '/');

        foreach (self::pathMap() as $path => $label) {
            if ($requestPath === $path || str_starts_with($requestPath, $path.'/')) {
                return self::allowsLabel($user, $label);
            }
        }

        return true; // halaman di luar menu (profil, dasbor, login) tidak dibatasi
    }
}
