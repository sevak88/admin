<?php

namespace WebtopUs\Admin\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use WebtopUs\Admin\Fields\UploadField;
use WebtopUs\Admin\Resource;

/**
 * Proof that the current admin uploaded a temporary file for one field.
 *
 * The token is encrypted, so a submitted form can never point a field at a
 * path the server did not store, or reuse an upload checked by another
 * field's rules.
 */
final class UploadToken
{
    /** Minutes an upload can wait for its form to be saved. */
    public const LIFETIME_MINUTES = 1440;

    public function __construct(
        public readonly string $disk,
        public readonly string $path,
        public readonly string $name,
        public readonly string $resource,
        public readonly string $attribute,
        public readonly ?string $record,
        public readonly string $user,
        public readonly int $expiresAt,
    ) {}

    public static function decode(string $token): ?self
    {
        try {
            $claims = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($claims)) {
            return null;
        }

        foreach (['disk', 'path', 'name', 'resource', 'attribute', 'user'] as $key) {
            if (! is_string($claims[$key] ?? null)) {
                return null;
            }
        }

        if (! is_int($claims['expires_at'] ?? null) || ! (is_string($claims['record'] ?? null) || ($claims['record'] ?? null) === null)) {
            return null;
        }

        return new self(
            $claims['disk'],
            $claims['path'],
            $claims['name'],
            $claims['resource'],
            $claims['attribute'],
            $claims['record'],
            $claims['user'],
            $claims['expires_at'],
        );
    }

    public function encode(): string
    {
        return Crypt::encryptString((string) json_encode([
            'disk' => $this->disk,
            'path' => $this->path,
            'name' => $this->name,
            'resource' => $this->resource,
            'attribute' => $this->attribute,
            'record' => $this->record,
            'user' => $this->user,
            'expires_at' => $this->expiresAt,
        ]));
    }

    /**
     * Determine whether this upload may fill the field on the given record, for the given user.
     */
    public function isFor(Resource $resource, UploadField $field, ?Model $record, ?string $user): bool
    {
        return $this->expiresAt > now()->getTimestamp()
            && $user !== null
            && $this->user === $user
            && $this->resource === $resource::uriKey()
            && $this->attribute === $field->attribute
            && $this->disk === $field->diskName()
            && $this->record === self::recordKey($record);
    }

    public static function recordKey(?Model $record): ?string
    {
        if ($record === null) {
            return null;
        }

        $key = $record->getRouteKey();

        return is_scalar($key) ? (string) $key : null;
    }
}
