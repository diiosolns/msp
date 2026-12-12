<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Phase 9D: each person uploads or removes their own profile photo (private storage, served by MediaController). */
final class ProfilePhotoController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validateWithBag('photo', [
            'photo' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
        ], ['photo.max' => 'The photo may not be larger than 2 MB.']);
        $path = $request->file('photo')->store('avatars/' . $user->getAuthIdentifier(), 'local');
        $old = DB::table('sys_users')->where('id', $user->getAuthIdentifier())->value('avatar_path');
        DB::table('sys_users')->where('id', $user->getAuthIdentifier())->update(['avatar_path' => $path, 'updated_at' => now()]);
        $this->forget($old);
        return redirect()->route('profile.edit')->with('success', 'Your profile photo has been updated.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $old = DB::table('sys_users')->where('id', $user->getAuthIdentifier())->value('avatar_path');
        DB::table('sys_users')->where('id', $user->getAuthIdentifier())->update(['avatar_path' => null, 'updated_at' => now()]);
        $this->forget($old);
        return redirect()->route('profile.edit')->with('success', 'Your profile photo has been removed.');
    }

    private function forget(?string $path): void
    {
        if ($path && str_starts_with($path, 'avatars/')) Storage::disk('local')->delete($path);
    }
}
