<?php

declare(strict_types=1);

namespace App\Support\Seeders;

use InvalidArgumentException;

final class PermissionCatalogue
{
    /** @return array<string, array{module: string, description: string}> */
    public static function all(): array
    {
        $config = config('microfinance_access');
        $permissions = [];
        foreach ($config['modules'] as $module => $actions) {
            foreach ($actions as $action) {
                $code = $module . '.' . $action;
                $permissions[$code] = [
                    'module' => $module,
                    'description' => ucfirst(str_replace(['.', '_'], [' / ', ' '], $module)) . ': ' . str_replace('_', ' ', $action),
                ];
            }
        }
        foreach ($config['legacy_permissions'] ?? [] as $code => $description) {
            $parts = explode('.', $code);
            $permissions[$code] = ['module' => $parts[0], 'description' => $description];
        }
        ksort($permissions);
        return $permissions;
    }

    /** @return list<string> */
    public static function forRole(array $patterns): array
    {
        $all = array_keys(self::all());
        $included = [];
        $excluded = [];
        foreach ($patterns as $pattern) {
            $negative = str_starts_with($pattern, '!');
            $match = $negative ? substr($pattern, 1) : $pattern;
            $regex = '/^' . str_replace('\\*', '.*', preg_quote($match, '/')) . '$/D';
            $hits = array_values(array_filter($all, static fn (string $code): bool => preg_match($regex, $code) === 1));
            if ($hits === []) {
                throw new InvalidArgumentException("Role pattern '{$pattern}' matches no permissions. Fix config/microfinance_access.php.");
            }
            foreach ($hits as $code) {
                if ($negative) $excluded[$code] = true;
                else $included[$code] = true;
            }
        }
        $result = array_values(array_diff(array_keys($included), array_keys($excluded)));
        sort($result);
        return $result;
    }
}
