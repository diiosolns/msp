<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * V1-D10: time-based one-time passwords (RFC 6238: HMAC-SHA1, 6 digits, 30-second steps) for sign-in.
 *
 * - The secret is created on enrolment and becomes active only after the user proves their authenticator shows the
 *   same code (confirm). Until then sign-in is unchanged.
 * - A code is accepted for the current step and one step either side (clock drift), and each step only once: the
 *   last accepted step is advanced with a conditional UPDATE, so two simultaneous requests cannot both use a code.
 * - Recovery codes are shown once; only their SHA-256 hashes are kept (encrypted). Each works once.
 */
final class TwoFactorService
{
    private const DIGITS = 6;
    private const PERIOD = 30;
    private const WINDOW = 1;
    private const RECOVERY_CODES = 8;
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    /** Starts (or restarts) enrolment: a new secret that is not yet required at sign-in. */
    public function begin(User $user): string
    {
        $secret = $this->newSecret();
        DB::table('sys_users')->where('id', $user->id)->update([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
            'updated_at' => now(),
        ]);
        $user->refresh();

        return $secret;
    }

    /** @return list<string>|null the recovery codes to show once, or null when the code does not match */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null) {
            return null;
        }
        if (! $this->consumeCode($user, $code)) {
            return null;
        }
        $codes = $this->storeRecoveryCodes($user);
        DB::table('sys_users')->where('id', $user->id)->whereNull('two_factor_confirmed_at')
            ->update(['two_factor_confirmed_at' => now(), 'updated_at' => now()]);
        $user->refresh();

        return $codes;
    }

    public function disable(User $user): void
    {
        DB::table('sys_users')->where('id', $user->id)->update([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null, 'two_factor_last_used_step' => null, 'updated_at' => now(),
        ]);
        $user->refresh();
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        return $this->storeRecoveryCodes($user);
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($this->recoveryHashes($user));
    }

    /** Verifies a one-time code and marks its time step used. */
    public function consumeCode(User $user, string $code, ?int $now = null): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code) || $user->two_factor_secret === null) {
            return false;
        }
        $secret = Crypt::decryptString($user->two_factor_secret);
        $current = intdiv($now ?? time(), self::PERIOD);
        for ($offset = -self::WINDOW; $offset <= self::WINDOW; $offset++) {
            $step = $current + $offset;
            if (! hash_equals($this->codeAt($secret, $step), $code)) {
                continue;
            }
            // Accept each step once: only advance when this step is newer than the last one used.
            $claimed = DB::table('sys_users')->where('id', $user->id)
                ->where(fn ($q) => $q->whereNull('two_factor_last_used_step')->orWhere('two_factor_last_used_step', '<', $step))
                ->update(['two_factor_last_used_step' => $step]);
            $user->refresh();

            return $claimed === 1;
        }

        return false;
    }

    /** Uses one recovery code (each works once). */
    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? ''));

        return DB::transaction(function () use ($user, $hash) {
            $locked = DB::table('sys_users')->where('id', $user->id)->lockForUpdate()->first();
            $hashes = $locked && $locked->two_factor_recovery_codes
                ? (array) json_decode(Crypt::decryptString($locked->two_factor_recovery_codes), true) : [];
            $index = array_search($hash, $hashes, true);
            if ($index === false) {
                return false;
            }
            unset($hashes[$index]);
            DB::table('sys_users')->where('id', $user->id)
                ->update(['two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_values($hashes)))]);
            $user->refresh();

            return true;
        });
    }

    /** otpauth:// URI for authenticator apps (entered by hand or from the key). */
    public function provisioningUri(User $user, string $secret): string
    {
        $issuer = (string) config('app.name', 'Microfinance');

        return 'otpauth://totp/'.rawurlencode($issuer.':'.$user->email)
            .'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits='.self::DIGITS.'&period='.self::PERIOD;
    }

    /** The code an authenticator shows for a time step (public for tests). */
    public function codeAt(string $base32Secret, int $step): string
    {
        $hmac = hash_hmac('sha1', pack('J', $step), $this->base32Decode($base32Secret), true);
        $offset = ord($hmac[19]) & 0x0F;
        $value = ((ord($hmac[$offset]) & 0x7F) << 24) | (ord($hmac[$offset + 1]) << 16)
            | (ord($hmac[$offset + 2]) << 8) | ord($hmac[$offset + 3]);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public function secretFor(User $user): ?string
    {
        return $user->two_factor_secret ? Crypt::decryptString($user->two_factor_secret) : null;
    }

    /** @return list<string> */
    private function storeRecoveryCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $codes[] = strtoupper(Str::random(5).'-'.Str::random(5));
        }
        $hashes = array_map(fn ($c) => hash('sha256', str_replace('-', '', $c)), $codes);
        DB::table('sys_users')->where('id', $user->id)
            ->update(['two_factor_recovery_codes' => Crypt::encryptString(json_encode($hashes)), 'updated_at' => now()]);
        $user->refresh();

        return $codes;
    }

    /** @return list<string> */
    private function recoveryHashes(User $user): array
    {
        return $user->two_factor_recovery_codes
            ? array_values((array) json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true)) : [];
    }

    private function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    private function base32Decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($secret, '='))) as $char) {
            $value = strpos(self::BASE32, $char);
            if ($value === false) {
                continue;
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
