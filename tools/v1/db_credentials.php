<?php

declare(strict_types=1);

/**
 * Writes a MariaDB client option file for the application's configured connection, so the backup and
 * restore scripts never put the database password on a command line or in a log.
 *
 *   php tools/v1/db_credentials.php <output-file> [database]
 *
 * The file is created with mode 0600; the calling script deletes it on exit. Prints the database name.
 */

$out = $argv[1] ?? '';
if ($out === '') {
    fwrite(STDERR, "usage: php tools/v1/db_credentials.php <output-file> [database]\n");
    exit(2);
}
ob_start(); // some application files emit stray whitespace while booting
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
ob_end_clean();

$c = config('database.connections.'.config('database.default'));
if (!in_array($c['driver'] ?? '', ['mysql', 'mariadb'], true)) {
    fwrite(STDERR, "The default connection is not MariaDB/MySQL.\n");
    exit(2);
}
$q = fn ($v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $v).'"';
$lines = ['[client]'];
if (!empty($c['unix_socket'])) {
    $lines[] = 'socket='.$q($c['unix_socket']);
} else {
    $lines[] = 'host='.$q($c['host'] ?? '127.0.0.1');
    $lines[] = 'port='.(int) ($c['port'] ?? 3306);
}
if (($c['username'] ?? '') !== '') {
    $lines[] = 'user='.$q($c['username']);
}
if (($c['password'] ?? '') !== '') {
    $lines[] = 'password='.$q($c['password']);
}
$old = umask(0077);
file_put_contents($out, implode("\n", $lines)."\n");
umask($old);
chmod($out, 0600);
echo ($argv[2] ?? '') !== '' ? $argv[2] : $c['database'], "\n";
