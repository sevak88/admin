<?php

namespace WebtopUs\Admin\TwoFactor;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use LogicException;
use WebtopUs\Admin\Notifications\TwoFactorCode;

/**
 * The second login step: the configured method, each admin's setup, recovery codes and emailed codes.
 *
 * Settings live in the `two_factor_*` columns of the admin user's table, read
 * and written through this class only. The secret is encrypted with the app
 * key, and recovery codes are kept as hashes, so neither can be read back.
 */
final class TwoFactor
{
    public const int RECOVERY_CODE_COUNT = 8;

    /**
     * Whether the second step is on for the app, from `admin.two_factor.enabled`.
     */
    public static function isEnabled(): bool
    {
        return (bool) config('admin.two_factor.enabled');
    }

    /**
     * The method new setups use, from `admin.two_factor.method`.
     *
     * @throws LogicException When the setting is not a known method.
     */
    public static function configuredMethod(): TwoFactorMethod
    {
        $value = config('admin.two_factor.method');
        $method = is_string($value) ? TwoFactorMethod::tryFrom($value) : null;

        if ($method === null) {
            $known = implode('", "', array_column(TwoFactorMethod::cases(), 'value'));

            throw new LogicException("admin.two_factor.method must be \"{$known}\".");
        }

        return $method;
    }

    /**
     * The method the admin confirmed, or null when they have not turned it on.
     */
    public static function methodOf(Model $user): ?TwoFactorMethod
    {
        if ($user->getAttribute('two_factor_confirmed_at') === null) {
            return null;
        }

        $method = $user->getAttribute('two_factor_method');

        return is_string($method) ? TwoFactorMethod::tryFrom($method) : null;
    }

    /**
     * Whether logging in as this admin needs a code: on for the app, and turned on by them.
     */
    public static function isRequiredFor(Model $user): bool
    {
        return self::isEnabled() && self::methodOf($user) !== null;
    }

    /**
     * Turn the second step on, and get the recovery codes to show once.
     *
     * @return list<string>
     */
    public static function enable(Model $user, TwoFactorMethod $method, ?string $secret = null, ?int $usedStep = null): array
    {
        $user->forceFill([
            'two_factor_method' => $method->value,
            'two_factor_secret' => $secret === null ? null : Crypt::encryptString($secret),
            'two_factor_last_step' => $usedStep,
            'two_factor_confirmed_at' => now(),
        ]);

        return self::regenerateRecoveryCodes($user);
    }

    public static function disable(Model $user): void
    {
        $user->forceFill([
            'two_factor_method' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /**
     * Replace the recovery codes, which ends the old ones, and get the new ones to show once.
     *
     * @return list<string>
     */
    public static function regenerateRecoveryCodes(Model $user): array
    {
        $codes = [];

        for ($index = 0; $index < self::RECOVERY_CODE_COUNT; $index++) {
            $codes[] = Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5));
        }

        $user->forceFill(['two_factor_recovery_codes' => json_encode(array_map(self::hash(...), $codes))])->save();

        return $codes;
    }

    public static function recoveryCodesLeft(Model $user): int
    {
        return count(self::recoveryCodeHashes($user));
    }

    /**
     * Use a recovery code. It works once, and is removed when it matches.
     */
    public static function useRecoveryCode(Model $user, string $code): bool
    {
        $hash = self::hash(Str::lower(trim($code)));
        $hashes = self::recoveryCodeHashes($user);
        $remaining = array_values(array_filter($hashes, fn (string $stored): bool => ! hash_equals($stored, $hash)));

        if (count($remaining) === count($hashes)) {
            return false;
        }

        $user->forceFill(['two_factor_recovery_codes' => json_encode($remaining)])->save();

        return true;
    }

    /**
     * Check a code from the admin's authenticator app. A code that matches cannot be used again.
     */
    public static function verifyAuthenticatorCode(Model $user, string $code): bool
    {
        $encrypted = $user->getAttribute('two_factor_secret');

        if (! is_string($encrypted) || $encrypted === '') {
            return false;
        }

        $lastStep = $user->getAttribute('two_factor_last_step');
        $step = Totp::verify(Crypt::decryptString($encrypted), $code, is_numeric($lastStep) ? (int) $lastStep : null);

        if ($step === null) {
            return false;
        }

        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    /**
     * Get an SVG QR code of the address, for an authenticator app to scan.
     */
    public static function qrCodeSvg(string $uri): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($uri);

        // Drop the XML declaration, so the SVG can sit inside a page.
        return trim(substr($svg, (int) strpos($svg, "\n") + 1));
    }

    /**
     * Get the address an authenticator app reads, labelled with the app name and the admin's email.
     */
    public static function provisioningUri(Model $user, string $secret): string
    {
        $appName = config('app.name');

        return Totp::provisioningUri($secret, is_string($appName) && $appName !== '' ? $appName : 'Admin', (string) $user->getAttribute('email'));
    }

    /**
     * Email a new 6-digit code to the admin, and keep only its hash in the session, under the key.
     */
    public static function sendEmailCode(Model $user, Session $session, string $key): void
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $minutes = self::emailCodeMinutes();

        $session->put($key, ['hash' => self::hash($code), 'expires_at' => now()->addMinutes($minutes)->getTimestamp()]);

        Notification::route('mail', (string) $user->getAttribute('email'))->notify(new TwoFactorCode($code, $minutes));
    }

    /**
     * Check an emailed code kept under the key. A code that matches is used up.
     */
    public static function verifyEmailCode(Session $session, string $key, string $code): bool
    {
        $stored = $session->get($key);

        if (! is_array($stored) || ! is_string($stored['hash'] ?? null) || ! is_int($stored['expires_at'] ?? null) || $stored['expires_at'] < now()->getTimestamp()) {
            return false;
        }

        if (! hash_equals($stored['hash'], self::hash(preg_replace('/\s+/', '', $code) ?? ''))) {
            return false;
        }

        $session->forget($key);

        return true;
    }

    /**
     * Minutes an emailed code stays valid, from `admin.two_factor.email_code_expire`.
     */
    public static function emailCodeMinutes(): int
    {
        $minutes = config('admin.two_factor.email_code_expire', 10);

        return is_numeric($minutes) ? max(1, (int) $minutes) : 10;
    }

    /**
     * @return list<string>
     */
    private static function recoveryCodeHashes(Model $user): array
    {
        $stored = $user->getAttribute('two_factor_recovery_codes');
        $hashes = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($hashes) ? array_values(array_filter($hashes, is_string(...))) : [];
    }

    /**
     * Codes are hashed with the app key, so a copy of the table cannot check guesses offline.
     */
    private static function hash(string $code): string
    {
        $key = config('app.key');

        return hash_hmac('sha256', $code, is_string($key) ? $key : '');
    }
}
