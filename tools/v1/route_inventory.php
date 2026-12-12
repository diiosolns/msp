<?php

declare(strict_types=1);

/*
 * V1 route inventory and route-to-role matrix generator.
 *
 * Usage: php tools/v1/route_inventory.php [output.json]
 *
 * Boots the application without a database query, re-registers the route files
 * exactly as bootstrap/app.php does through a recording collection, so that
 * registrations which Laravel silently overwrites (same method + URI, or same
 * route name) are detected. Every controller action is resolved by reflection
 * and its source, plus the services/policies/form requests it reaches (bounded
 * depth), is scanned for permission codes from the catalogue, tenant/branch
 * handling, data writes and the response it produces.
 *
 * The scan is static and heuristic: it reports what the code checks, not what a
 * particular user will experience. Runtime behaviour is asserted separately by
 * tests/Feature/V1 tests.
 */

use App\Support\Seeders\PermissionCatalogue;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route as RouteFacade;

$root = dirname(__DIR__, 2);
// Deterministic output: dev-only providers (e.g. debugbar) register extra routes.
foreach (['APP_ENV' => 'testing', 'DEBUGBAR_ENABLED' => 'false'] as $k => $v) {
    putenv("{$k}={$v}");
    $_ENV[$k] = $_SERVER[$k] = $v;
}
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

final class RecordingRouteCollection extends RouteCollection
{
    /** @var list<array{route: Route, seq: int}> */
    public array $registrations = [];
    private int $seq = 0;

    public function add(Route $route)
    {
        $this->registrations[] = ['route' => $route, 'seq' => ++$this->seq];
        return parent::add($route);
    }
}

$router = $app['router'];
$runtime = $router->getRoutes();
$recording = new RecordingRouteCollection();
$router->setRoutes($recording);

// Mirror Application::configure()->withRouting(web:, api:, health:).
RouteFacade::middleware('web')->group($root . '/routes/web.php');
RouteFacade::middleware('api')->prefix('api')->group($root . '/routes/api.php');
RouteFacade::get('/up', fn () => 'health')->name(null);
// Routes registered by package/service providers (Sanctum, storage, etc.) are not in
// the route files; keep them, marked by origin, so the inventory equals the runtime list.
$fromFiles = [];
foreach ($recording->registrations as $reg) {
    foreach ($reg['route']->methods() as $verb) {
        $fromFiles[$verb . ' ' . $reg['route']->uri()] = true;
    }
}
$packageRoutes = [];
foreach ($runtime->getRoutes() as $route) {
    $known = false;
    foreach ($route->methods() as $verb) {
        $known = $known || isset($fromFiles[$verb . ' ' . $route->uri()]);
    }
    if (!$known) {
        $recording->add($route);
        $packageRoutes[spl_object_id($route)] = true;
    }
}
$recording->refreshNameLookups();
$recording->refreshActionLookups();

$catalogue = array_keys(PermissionCatalogue::all());
$catalogueSet = array_flip($catalogue);

$roles = [];
foreach ((array) config('microfinance_access.roles', []) as $name => $patterns) {
    $roles[$name] = PermissionCatalogue::forRole((array) $patterns);
}

/* ---------------------------------------------------------------- helpers */

function method_source(ReflectionFunctionAbstract $m): string
{
    $file = $m->getFileName();
    if (!$file || !is_file($file)) {
        return '';
    }
    $lines = file($file);
    return implode('', array_slice($lines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
}

function rel(string $path): string
{
    return ltrim(str_replace(dirname(__DIR__, 2), '', $path), '/');
}

/** @return array<string, string> property => class, from typed properties and promoted ctor params. */
function property_types(ReflectionClass $class): array
{
    $types = [];
    foreach ($class->getProperties() as $p) {
        $t = $p->getType();
        if ($t instanceof ReflectionNamedType && !$t->isBuiltin()) {
            $types[$p->getName()] = $t->getName();
        }
    }
    return $types;
}

/**
 * Collects source of a method and, to a bounded depth, of the methods it calls on
 * $this, on typed $this->properties, on typed parameters, statically, and of
 * FormRequest::authorize/rules for typed request parameters.
 *
 * @return array<string, string> "Class::method" => source
 */
function trace(string $class, string $method, int $depth, array &$seen = []): array
{
    $key = $class . '::' . $method;
    if (isset($seen[$key]) || $depth < 0 || !class_exists($class) && !interface_exists($class)) {
        return [];
    }
    $seen[$key] = true;
    try {
        $rc = new ReflectionClass($class);
        if (!$rc->hasMethod($method)) {
            return [];
        }
        $rm = $rc->getMethod($method);
    } catch (Throwable) {
        return [];
    }
    if (str_starts_with((string) $rm->getFileName(), dirname(__DIR__, 2) . '/vendor/')) {
        return [];
    }
    $src = method_source($rm);
    $out = [$key => $src];
    $props = property_types($rc);

    $params = [];
    foreach ($rm->getParameters() as $p) {
        $t = $p->getType();
        if ($t instanceof ReflectionNamedType && !$t->isBuiltin()) {
            $params[$p->getName()] = $t->getName();
            if (is_subclass_of($t->getName(), Illuminate\Foundation\Http\FormRequest::class)) {
                foreach (['authorize', 'rules', 'prepareForValidation', 'after', 'withValidator'] as $fm) {
                    $out += trace($t->getName(), $fm, 0, $seen);
                }
            }
        }
    }

    if ($depth === 0) {
        return $out;
    }

    if (preg_match_all('/\$this->([A-Za-z_]\w*)\(/', $src, $m)) {
        foreach (array_unique($m[1]) as $called) {
            $owner = $rc->hasMethod($called) ? $rc->getMethod($called)->getDeclaringClass()->getName() : $class;
            $out += trace($owner, $called, $depth - 1, $seen);
        }
    }
    if (preg_match_all('/\$this->([A-Za-z_]\w*)->([A-Za-z_]\w*)\(/', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as [, $prop, $called]) {
            if (isset($props[$prop])) {
                $out += trace($props[$prop], $called, $depth - 1, $seen);
            }
        }
    }
    if (preg_match_all('/\$([A-Za-z_]\w*)->([A-Za-z_]\w*)\(/', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as [, $var, $called]) {
            if ($var !== 'this' && isset($params[$var])) {
                $out += trace($params[$var], $called, $depth - 1, $seen);
            }
        }
    }
    // app(Foo::class)->bar(  and  Foo::bar(
    $uses = use_map((string) $rm->getFileName(), $rc->getNamespaceName());
    if (preg_match_all('/app\(\s*\\\\?([A-Z][\w\\\\]*)::class\s*\)->([A-Za-z_]\w*)\(/', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as [, $short, $called]) {
            $out += trace(resolve_name($short, $uses, $rc->getNamespaceName()), $called, $depth - 1, $seen);
        }
    }
    if (preg_match_all('/(?<![\w\\\\$>])\\\\?([A-Z][\w\\\\]*)::([a-z]\w*)\(/', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as [, $short, $called]) {
            if (in_array($short, ['DB', 'Schema', 'Gate', 'Auth', 'Route', 'Log', 'Str', 'Arr', 'Carbon', 'Cache', 'Storage', 'Mail', 'Validator', 'Rule', 'Hash', 'Http', 'Session', 'Response', 'URL', 'View', 'Config', 'App', 'self', 'static', 'parent'], true)) {
                continue;
            }
            $out += trace(resolve_name($short, $uses, $rc->getNamespaceName()), $called, $depth - 1, $seen);
        }
    }
    return $out;
}

function use_map(string $file, string $ns): array
{
    static $cache = [];
    if (isset($cache[$file])) {
        return $cache[$file];
    }
    $map = [];
    if (is_file($file)) {
        $code = file_get_contents($file);
        if (preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?\s*;/m', $code, $m, PREG_SET_ORDER)) {
            foreach ($m as $u) {
                $alias = $u[2] ?? '' ?: substr($u[1], strrpos('\\' . $u[1], '\\'));
                $map[$alias] = $u[1];
            }
        }
        // grouped use statements: use A\B\{C, D};
        if (preg_match_all('/^use\s+([\w\\\\]+)\\\\\{([^}]*)\}\s*;/m', $code, $m, PREG_SET_ORDER)) {
            foreach ($m as $g) {
                foreach (array_filter(array_map('trim', explode(',', $g[2]))) as $item) {
                    $map[$item] = $g[1] . '\\' . $item;
                }
            }
        }
    }
    return $cache[$file] = $map;
}

function resolve_name(string $short, array $uses, string $ns): string
{
    $short = ltrim($short, '\\');
    $first = explode('\\', $short)[0];
    if (isset($uses[$first])) {
        return $uses[$first] . substr($short, strlen($first));
    }
    return class_exists($short) ? $short : $ns . '\\' . $short;
}

function analyse(array $sources, array $catalogueSet): array
{
    $all = implode("\n", $sources);
    preg_match_all("/['\"]([a-z_]+(?:\.[a-z_\-]+)+)['\"]/", $all, $m);
    $codes = array_values(array_unique(array_filter($m[1], fn ($c) => isset($catalogueSet[$c]))));
    sort($codes);

    preg_match_all('/->authorize\(\s*[\'"]([\w.-]+)[\'"]/', $all, $a);
    preg_match_all('/Gate::(?:allows|denies|authorize|check)\(\s*[\'"]([\w.-]+)[\'"]/', $all, $g);

    $writes = [];
    if (preg_match_all("/DB::table\(\s*'([a-z_]+)'(?:\s*,\s*'[a-z]+')?\s*\)(?:(?!;).)*?->(insert\w*|update\w*|upsert|delete|increment|decrement)\(/s", $all, $w, PREG_SET_ORDER)) {
        foreach ($w as $x) {
            $writes[$x[1]][] = $x[2];
        }
    }
    if (preg_match_all('/([A-Z]\w+)::(create|insert|updateOrCreate|firstOrCreate|upsert|forceCreate|query\(\)->(?:insert|update|delete))\(/', $all, $w, PREG_SET_ORDER)) {
        foreach ($w as $x) {
            $writes['model:' . $x[1]][] = $x[2];
        }
    }
    $modelWrites = preg_match('/->(save|update|delete|forceDelete|restore|increment|decrement|fill\([^)]*\)->save)\(/', $all) === 1;
    foreach ($writes as $t => $ops) {
        $writes[$t] = array_values(array_unique($ops));
    }
    ksort($writes);

    preg_match_all("/(?:view|View::make)\(\s*'([\w.\-:]+)'/", $all, $views);
    preg_match_all("/(?:route|redirect\(\)->route|to_route)\(\s*'([\w.\-]+)'/", $all, $redirects);

    // Codes passed directly to a permission check, whether or not they exist in the catalogue.
    preg_match_all("/(?:->manage|canManage|->permitted|permitted|->can|->cannot|->allows|->denies|hasPermission\w*|requirePermission\w*|ensurePermission\w*|->check)\(\s*(?:\$\w+\s*,\s*)?['\"]([a-z_]+(?:\.[a-z_\-]+)+)['\"]/", $all, $chk);
    $checked = array_values(array_unique($chk[1]));
    sort($checked);
    $unknown = array_values(array_filter($checked, fn ($c) => !isset($catalogueSet[$c])));

    return [
        'permission_codes' => array_values(array_unique(array_merge($codes, $unknown))),
        'checked_codes' => $checked,
        'non_catalogue_codes' => $unknown,
        'gate_abilities' => array_values(array_unique(array_merge($a[1], $g[1]))),
        'tenant_access_manage' => (bool) preg_match('/->manage\(|canManage\(/', $all),
        'policy_permitted_helper' => (bool) preg_match('/->permitted\(|permitted\(\$/', $all),
        'owner_bypass' => (bool) preg_match('/is_owner/', $all),
        'platform_admin_check' => (bool) preg_match('/is_platform_admin|isPlatformAdmin\(/', $all),
        'tenant_scoped' => (bool) preg_match('/tenant_id|TenantContext|TenantAccess|BelongsToTenant|tenantId\(/', $all),
        'branch_scoped' => (bool) preg_match('/branch_id|visibleBranchIds|allowedBranch|branchIds|BranchScope|branch_user_assignments/i', $all),
        'maker_checker' => (bool) preg_match('/maker|checker|created_by\s*[!=]==?|submitted_by|self[- ]?approv|same user/i', $all),
        'amount_limit' => (bool) preg_match('/approval_limit|ApprovalLimitResolver|max_amount|limit_amount/i', $all),
        'transaction' => (bool) preg_match('/DB::transaction|beginTransaction/', $all),
        'row_lock' => (bool) preg_match('/lockForUpdate|sharedLock/', $all),
        'audit' => (bool) preg_match('/audit_logs|->record\(|AuditService|activity\(\)|SecurityEventService/', $all),
        'writes' => $writes,
        'model_instance_writes' => $modelWrites,
        'views' => array_values(array_unique($views[1])),
        'redirect_routes' => array_values(array_unique($redirects[1])),
        'json' => (bool) preg_match('/response\(\)->json|JsonResponse|->toJson\(/', $all),
        'download' => (bool) preg_match('/->download\(|streamDownload|BinaryFileResponse|Storage::.*download/', $all),
        'abort_501' => (bool) preg_match('/unavailable\(|abort\(\s*501/', $all),
        'uses_scoped_records' => (bool) preg_match('/->scopedQuery\(|->browse\(|->findRecord\(|->tenantId\(\$request\)/', $all),
    ];
}

/* ------------------------------------------------------------ inventory */

$byKey = [];
$byName = [];
foreach ($recording->registrations as $reg) {
    $r = $reg['route'];
    foreach ($r->methods() as $verb) {
        if ($verb === 'HEAD') {
            continue;
        }
        $byKey[$verb . ' ' . ($r->getDomain() ?? '') . $r->uri()][] = $reg['seq'];
    }
    if ($r->getName()) {
        $byName[$r->getName()][] = $reg['seq'];
    }
}

$entries = [];
foreach ($recording->registrations as $reg) {
    /** @var Route $r */
    $r = $reg['route'];
    $verbs = array_values(array_diff($r->methods(), ['HEAD']));
    $action = $r->getAction();
    $uses = $action['uses'] ?? null;
    // Under route:cache closures are stored serialized; report them as closures either way.
    if (is_string($uses) && str_contains($uses, 'SerializableClosure')) {
        $uses = null;
    }
    $controller = null;
    $method = null;
    $resolution = 'closure';
    $file = null;
    $line = null;
    $analysis = null;

    if (is_string($uses) && str_contains($uses, '@')) {
        [$controller, $method] = explode('@', $uses, 2);
        if (!class_exists($controller)) {
            $resolution = 'missing_controller';
        } elseif (!method_exists($controller, $method)) {
            $resolution = method_exists($controller, '__call') ? 'magic_call' : 'missing_method';
        } else {
            $rm = new ReflectionMethod($controller, $method);
            $resolution = $rm->isPublic() ? 'ok' : 'not_public';
            $file = rel((string) $rm->getFileName());
            $line = $rm->getStartLine();
            $sources = trace($controller, $method, 3);
            $analysis = analyse($sources, $catalogueSet);
            $analysis['traced'] = array_keys($sources);
        }
    } elseif (($action['controller'] ?? null) === null && isset($r->defaults['view'])) {
        $resolution = 'view';
        $analysis = ['views' => [$r->defaults['view']], 'permission_codes' => []];
    }

    $shadowedBy = [];
    foreach ($verbs as $verb) {
        $seqs = $byKey[$verb . ' ' . ($r->getDomain() ?? '') . $r->uri()];
        if (end($seqs) !== $reg['seq']) {
            $shadowedBy[] = $verb . ' (later registration #' . end($seqs) . ')';
        }
    }
    $nameOverwritten = $r->getName() && end($byName[$r->getName()]) !== $reg['seq'];

    $mw = [];
    try {
        $mw = array_values(array_map(fn ($m) => is_string($m) ? $m : get_debug_type($m), $r->gatherMiddleware()));
    } catch (Throwable $e) {
        $mw = ['<error: ' . $e->getMessage() . '>'];
    }

    $context = match (true) {
        in_array('platform.admin', $mw, true) => 'platform',
        in_array('tenant', $mw, true) => 'tenant',
        in_array('guest', $mw, true) => 'guest',
        str_starts_with($r->uri(), 'api/') => 'api',
        in_array('auth', $mw, true) || in_array('auth:sanctum', $mw, true) => 'authenticated',
        default => 'public',
    };

    $entries[] = [
        'seq' => $reg['seq'],
        'origin' => isset($packageRoutes[spl_object_id($r)]) ? 'provider' : 'route-file',
        'methods' => $verbs,
        'uri' => $r->uri(),
        'name' => $r->getName(),
        'action' => is_string($uses) ? $uses : ($resolution === 'view' ? 'view:' . $r->defaults['view'] : 'Closure'),
        'resolution' => $resolution,
        'source' => $file ? $file . ':' . $line : null,
        'middleware' => $mw,
        'wheres' => $r->wheres,
        'context' => $context,
        'runtime_active' => $shadowedBy === [],
        'shadowed' => $shadowedBy,
        'name_overwritten' => (bool) $nameOverwritten,
        'analysis' => $analysis,
        // Decision D-5: the platform.* code EnsurePlatformAdmin requires (config/platform_route_permissions.php).
        'platform_code' => $context === 'platform' ? (config('platform_route_permissions', [])[(string) $r->getName()] ?? null) : null,
    ];
}

/* --------------------------------------------- order-dependent capture check */
// A literal segment registered after a parameter route with the same prefix
// and no constraint is unreachable (e.g. GET /approvals/{id} before /approvals/mine).
$captures = [];
foreach ($entries as $i => $e) {
    foreach ($entries as $j => $f) {
        if ($j >= $i || array_intersect($e['methods'], $f['methods']) === []) {
            continue;
        }
        $a = explode('/', $e['uri']);
        $b = explode('/', $f['uri']);
        if (count($a) !== count($b) || $e['uri'] === $f['uri']) {
            continue;
        }
        $captured = true;
        foreach ($a as $k => $seg) {
            $other = $b[$k];
            if ($seg === $other) {
                continue;
            }
            if (preg_match('/^\{(\w+)\??\}$/', $other, $pm)) {
                $pattern = $f['wheres'][$pm[1]] ?? null;
                if (preg_match('/^\{/', $seg)) { $captured = false; break; }
                if ($pattern !== null && !preg_match('#^' . $pattern . '$#', $seg)) { $captured = false; break; }
                continue;
            }
            $captured = false;
            break;
        }
        if ($captured && $f['runtime_active']) {
            $captures[] = ['unreachable' => implode('|', $e['methods']) . ' ' . $e['uri'], 'captured_by' => $f['uri'], 'captured_by_name' => $f['name']];
            $entries[$i]['captured_by'] = $f['uri'];
        }
    }
}

/* -------------------------------------------------------------- role matrix */
foreach ($entries as &$e) {
    $codes = $e['analysis']['permission_codes'] ?? [];
    $matrix = [];
    foreach ($roles as $role => $granted) {
        if (str_starts_with($role, 'Platform ')) {
            $matrix[$role] = $e['context'] === 'platform'
                ? (in_array($e['platform_code'], $granted, true) ? 'allow' : 'deny') : 'n/a';
            continue;
        }
        if ($e['context'] !== 'tenant') {
            $matrix[$role] = $e['context'] === 'platform' ? 'deny' : 'n/a';
            continue;
        }
        if ($codes === []) {
            $matrix[$role] = 'member';
            continue;
        }
        $have = array_intersect($codes, $granted);
        $matrix[$role] = count($have) === count($codes) ? 'all' : (count($have) > 0 ? 'some' : 'none');
    }
    $matrix['__institution_owner_flag'] = $e['context'] === 'tenant'
        ? (($e['analysis']['owner_bypass'] ?? false) ? 'bypass' : 'role-dependent') : 'n/a';
    $matrix['__platform_admin'] = match ($e['context']) {
        'platform' => 'requires a platform role granting '.($e['platform_code'] ?? '(undeclared: refused)'),
        'tenant' => 'platform roles grant nothing here: needs tenant membership and tenant rules',
        default => 'n/a',
    };
    $e['roles'] = $matrix;
}
unset($e);

$runtimeCount = count($runtime->getRoutes());
$out = [
    'generated_at' => date(DATE_ATOM),
    'generator' => 'tools/v1/route_inventory.php',
    'laravel' => $app->version(),
    'counts' => [
        'source_registrations' => count($entries),
        'runtime_routes' => $runtimeCount,
        'shadowed_registrations' => count(array_filter($entries, fn ($e) => !$e['runtime_active'])),
        'overwritten_names' => count(array_filter($entries, fn ($e) => $e['name_overwritten'])),
        'order_captured' => count($captures),
        'routes_checking_non_catalogue_codes' => count(array_filter($entries, fn ($e) => ($e['analysis']['non_catalogue_codes'] ?? []) !== [])),
        'platform_routes_without_code' => count(array_filter($entries, fn ($e) => $e['context'] === 'platform' && $e['platform_code'] === null)),
        'missing_actions' => count(array_filter($entries, fn ($e) => in_array($e['resolution'], ['missing_controller', 'missing_method', 'not_public'], true))),
    ],
    'roles' => array_map(fn ($c) => count($c), $roles),
    'role_permissions' => $roles,
    'order_captures' => $captures,
    'routes' => $entries,
];

$target = $argv[1] ?? $root . '/docs/v1/route_role_matrix.json';
@mkdir(dirname($target), 0775, true);
file_put_contents($target, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
fwrite(STDOUT, json_encode($out['counts']) . "\n");
