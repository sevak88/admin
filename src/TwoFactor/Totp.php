<?php

namespace WebtopUs\Admin\TwoFactor;

use InvalidArgumentException;

/**
 * Time-based one-time passwords (RFC 6238), as Google Authenticator and similar apps make them.
 *
 * Codes have 6 digits, change every 30 seconds and use HMAC-SHA1, which is what
 * every authenticator app supports.
 */
final class Totp
{
    public const int PERIOD = 30;

    public const int DIGITS = 6;

    /** Codes from one period before and after are accepted, for clocks that drift. */
    public const int WINDOW = 1;

    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Make a new random secret of 160 bits, base32 encoded as the apps expect.
     */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /**
     * Get the 30-second step a time falls in.
     */
    public static function step(?int $timestamp = null): int
    {
        return intdiv($timestamp ?? now()->getTimestamp(), self::PERIOD);
    }

    /**
     * Get the code for a step.
     */
    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($number % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Find the step a code belongs to, near now, or null when it matches none.
     *
     * Steps up to $lastUsedStep are refused, so a code cannot be used twice.
     */
    public static function verify(string $secret, string $code, ?int $lastUsedStep = null, ?int $timestamp = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (preg_match('/^\d{'.self::DIGITS.'}$/', $code) !== 1) {
            return null;
        }

        $current = self::step($timestamp);

        for ($step = $current - self::WINDOW; $step <= $current + self::WINDOW; $step++) {
            if ($lastUsedStep !== null && $step <= $lastUsedStep) {
                continue;
            }

            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Get the address an authenticator app reads from a QR code.
     */
    public static function provisioningUri(string $secret, string $issuer, string $accountName): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($accountName).'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    public static function base32Encode(string $bytes): string
    {
        $encoded = '';
        $buffer = 0;
        $bitCount = 0;

        foreach (str_split($bytes) as $byte) {
            $buffer = ($buffer << 8) | ord($byte);
            $bitCount += 8;

            while ($bitCount >= 5) {
                $bitCount -= 5;
                $encoded .= self::ALPHABET[($buffer >> $bitCount) & 31];
            }

            $buffer &= (1 << $bitCount) - 1;
        }

        if ($bitCount > 0) {
            $encoded .= self::ALPHABET[($buffer << (5 - $bitCount)) & 31];
        }

        return $encoded;
    }

    /**
     * @throws InvalidArgumentException When the text is not base32.
     */
    public static function base32Decode(string $encoded): string
    {
        $bytes = '';
        $buffer = 0;
        $bitCount = 0;

        foreach (str_split(strtoupper(rtrim(str_replace(' ', '', $encoded), '='))) as $character) {
            $value = strpos(self::ALPHABET, $character);

            if ($value === false) {
                throw new InvalidArgumentException('The two-factor secret is not base32.');
            }

            $buffer = ($buffer << 5) | $value;
            $bitCount += 5;

            if ($bitCount >= 8) {
                $bitCount -= 8;
                $bytes .= chr(($buffer >> $bitCount) & 0xFF);
                $buffer &= (1 << $bitCount) - 1;
            }
        }

        return $bytes;
    }
}
