<?php

namespace WebtopUs\Admin\Diagnostics;

/**
 * One problem admin:doctor found, with what to do about it.
 */
final readonly class Finding
{
    public function __construct(
        public Severity $severity,
        public string $message,
        public ?string $hint = null,
        public ?string $subject = null,
    ) {}

    public static function error(string $message, ?string $hint = null, ?string $subject = null): self
    {
        return new self(Severity::Error, $message, $hint, $subject);
    }

    public static function warning(string $message, ?string $hint = null, ?string $subject = null): self
    {
        return new self(Severity::Warning, $message, $hint, $subject);
    }

    /**
     * @return array{severity: string, message: string, hint: ?string, subject: ?string}
     */
    public function toArray(): array
    {
        return [
            'severity' => $this->severity->value,
            'message' => $this->message,
            'hint' => $this->hint,
            'subject' => $this->subject,
        ];
    }
}
