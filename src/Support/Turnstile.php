<?php

namespace WebtopUs\Admin\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Cloudflare Turnstile on the auth pages: whether it is on, and the server's check of the widget's token.
 *
 * It is on while both keys are set. A token that cannot be checked is refused, so an outage never lets bots in.
 */
class Turnstile
{
    public const string FIELD = 'cf-turnstile-response';

    /** The pages that can show the widget, named as their views. */
    public const array PAGES = ['login', 'register', 'forgot-password', 'reset-password'];

    private const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const int MAX_TOKEN_LENGTH = 2048;

    /** Error codes about the visitor's token. Any other means the keys or the service are at fault. */
    private const array TOKEN_ERRORS = ['missing-input-response', 'invalid-input-response', 'timeout-or-duplicate'];

    public static function isEnabled(): bool
    {
        return self::siteKey() !== '' && self::secretKey() !== '';
    }

    public static function protects(string $page): bool
    {
        return self::isEnabled() && in_array($page, (array) config('admin.turnstile.pages'), true);
    }

    public static function siteKey(): string
    {
        return trim((string) config('admin.turnstile.site_key'));
    }

    public static function secretKey(): string
    {
        return trim((string) config('admin.turnstile.secret_key'));
    }

    /**
     * The name Cloudflare reports with the token, so a token from one form cannot be used on another.
     */
    public static function action(string $page): string
    {
        return 'admin-'.$page;
    }

    /**
     * Refuse the request unless its token passes, when the page is protected.
     *
     * @throws ValidationException When the token is missing, refused or cannot be checked.
     */
    public static function verify(Request $request, string $page): void
    {
        if (! self::protects($page)) {
            return;
        }

        $token = $request->input(self::FIELD);

        if (! is_string($token) || $token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            self::refuse('turnstile_failed');
        }

        $result = self::check($token);

        if (($result['success'] ?? false) === true) {
            // Cloudflare's test keys report no action.
            $action = $result['action'] ?? '';

            if ($action !== '' && $action !== self::action($page)) {
                self::refuse('turnstile_failed');
            }

            return;
        }

        $errors = array_values(array_filter((array) ($result['error-codes'] ?? []), is_string(...)));

        if ($errors !== [] && array_diff($errors, self::TOKEN_ERRORS) === []) {
            self::refuse('turnstile_failed');
        }

        Log::error('The admin could not verify a Cloudflare Turnstile token, so the form was refused.', ['errors' => $errors]);

        self::refuse('turnstile_unavailable');
    }

    /**
     * Ask Cloudflare about the token. The idempotency key lets a retry repeat the question, as a token works once.
     *
     * @return array<array-key, mixed> Empty when there is no usable answer.
     */
    private static function check(string $token): array
    {
        try {
            $answer = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->retry(2, 200, fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()), throw: false)
                ->post(self::VERIFY_URL, [
                    'secret' => self::secretKey(),
                    'response' => $token,
                    'idempotency_key' => (string) Str::uuid(),
                ])
                ->json();
        } catch (ConnectionException) {
            return [];
        }

        return is_array($answer) ? $answer : [];
    }

    /**
     * @throws ValidationException
     */
    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages([self::FIELD => __("admin::auth.{$message}")]);
    }
}
