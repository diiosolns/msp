<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 9D: profile photos and institution logos are kept in private storage and served by the application to
 * signed-in people who may see them. This does not depend on `php artisan storage:link` or on APP_URL, which is
 * why uploaded logos did not show on hosts where the public storage link was missing or APP_URL differed.
 */
final class MediaController extends Controller
{
    public function avatar(Request $request, string $user): Response
    {
        abort_unless(ctype_digit($user), 404);
        $viewer = $request->user();
        $id = (int) $user;
        $allowed = (int) $viewer->getAuthIdentifier() === $id
            || $this->platformStaff($viewer)
            || DB::table('tenant_users as a')->join('tenant_users as b', 'b.tenant_id', '=', 'a.tenant_id')
                ->where('a.user_id', $viewer->getAuthIdentifier())->where('a.status', 'active')
                ->where('b.user_id', $id)->exists();
        abort_unless($allowed, 404);
        return $this->stream((string) DB::table('sys_users')->where('id', $id)->value('avatar_path'));
    }

    public function logo(Request $request, string $tenant): Response
    {
        abort_unless(ctype_digit($tenant), 404);
        $viewer = $request->user();
        $id = (int) $tenant;
        $allowed = $this->platformStaff($viewer)
            || DB::table('tenant_users')->where('tenant_id', $id)->where('user_id', $viewer->getAuthIdentifier())->where('status', 'active')->exists();
        abort_unless($allowed, 404);
        return $this->stream((string) DB::table('tenant_institutions')->where('id', $id)->value('logo_path'));
    }

    private function platformStaff(object $viewer): bool
    {
        return (bool) ($viewer->is_platform_admin ?? false) && ($viewer->status ?? '') === 'active';
    }

    /** New uploads are on the private disk; logos uploaded before Phase 9D are on the public disk. */
    private function stream(string $path): Response
    {
        abort_if($path === '' || str_contains($path, '..'), 404);
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                $mime = Storage::disk($disk)->mimeType($path) ?: 'application/octet-stream';
                abort_unless(in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true), 404);
                return Storage::disk($disk)->response($path, null, [
                    'Content-Type' => $mime,
                    'Cache-Control' => 'private, max-age=86400',
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Disposition' => 'inline',
                ]);
            }
        }
        abort(404);
    }
}
