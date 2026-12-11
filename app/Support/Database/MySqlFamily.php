<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/** MariaDB is served by either Laravel's "mysql" or "mariadb" driver; both behave the same here. */
final class MySqlFamily
{
    public static function is(?ConnectionInterface $connection = null): bool
    {
        return in_array(($connection ?? DB::connection())->getDriverName(), ['mysql', 'mariadb'], true);
    }
}
