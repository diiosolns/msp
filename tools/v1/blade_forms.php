<?php

declare(strict_types=1);

/*
 * Cross-checks every Blade <form> and route() reference against the runtime route table.
 * Usage: php tools/v1/blade_forms.php [output.json]
 * Reports: forms whose named route is missing, forms whose effective verb
 * (method + @method spoofing) is not accepted by that route, forms without @csrf,
 * and route() names referenced anywhere in views that do not exist.
 */

use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$routes = $app['router']->getRoutes();
$routes->refreshNameLookups();

$forms = [];
$missingNames = [];
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/resources/views', FilesystemIterator::SKIP_DOTS));
foreach ($iter as $file) {
    if (!str_ends_with($file->getFilename(), '.blade.php')) {
        continue;
    }
    $path = ltrim(str_replace($root, '', $file->getPathname()), '/');
    $code = file_get_contents($file->getPathname());

    if (preg_match_all("/route\(\s*'([\w.\-]+)'/", $code, $m, PREG_OFFSET_CAPTURE)) {
        foreach ($m[1] as [$name, $offset]) {
            if (!$routes->hasNamedRoute($name)) {
                $line = substr_count(substr($code, 0, $offset), "\n") + 1;
                $missingNames[] = ['view' => $path . ':' . $line, 'route' => $name];
            }
        }
    }

    if (!preg_match_all('/<form\b(.*?)>(.*?)<\/form>/is', $code, $fm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        continue;
    }
    foreach ($fm as $f) {
        [$attrs] = $f[1];
        [$body] = $f[2];
        $line = substr_count(substr($code, 0, $f[0][1]), "\n") + 1;
        $method = 'GET';
        if (preg_match('/method\s*=\s*"([a-z]+)"/i', $attrs, $mm)) {
            $method = strtoupper($mm[1]);
        }
        $spoof = null;
        if (preg_match("/@method\(\s*'([a-z]+)'\s*\)|name=\"_method\"\s+value=\"([a-z]+)\"/i", $body, $sm)) {
            $spoof = strtoupper($sm[1] ?: $sm[2]);
        }
        $effective = ($method === 'POST' && $spoof) ? $spoof : $method;
        $routeName = null;
        if (preg_match("/action\s*=\s*\"\{\{\s*route\(\s*'([\w.\-]+)'/", $attrs, $am)) {
            $routeName = $am[1];
        }
        $status = 'ok';
        $accepts = null;
        if ($routeName === null) {
            $status = preg_match('/action\s*=/', $attrs) ? 'non_route_action' : 'no_action_self_post';
        } elseif (!$routes->hasNamedRoute($routeName)) {
            $status = 'missing_route';
        } else {
            $named = $routes->getByName($routeName);
            $accepts = [];
            // Any route on the same URI may serve the verb (e.g. GET register / POST register.store).
            foreach ($routes->getRoutes() as $candidate) {
                if ($candidate->uri() === $named->uri() && $candidate->getDomain() === $named->getDomain()) {
                    $accepts = array_merge($accepts, array_diff($candidate->methods(), ['HEAD']));
                }
            }
            $accepts = array_values(array_unique($accepts));
            if (!in_array($effective, $accepts, true)) {
                $status = 'verb_mismatch';
            }
        }
        $csrf = (bool) preg_match('/@csrf|csrf_field\(\)|name="_token"/', $body);
        $forms[] = [
            'view' => $path . ':' . $line,
            'route' => $routeName,
            'verb' => $effective,
            'route_accepts' => $accepts,
            'csrf' => $csrf,
            'status' => $status,
        ];
    }
}

$summary = [
    'forms' => count($forms),
    'missing_route' => count(array_filter($forms, fn ($f) => $f['status'] === 'missing_route')),
    'verb_mismatch' => count(array_filter($forms, fn ($f) => $f['status'] === 'verb_mismatch')),
    'state_changing_without_csrf' => count(array_filter($forms, fn ($f) => $f['verb'] !== 'GET' && !$f['csrf'])),
    'missing_route_references' => count($missingNames),
];
$target = $argv[1] ?? $root . '/docs/v1/blade_forms.json';
@mkdir(dirname($target), 0775, true);
file_put_contents($target, json_encode(['summary' => $summary, 'forms' => $forms, 'missing_route_references' => $missingNames], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
fwrite(STDOUT, json_encode($summary) . "\n");
