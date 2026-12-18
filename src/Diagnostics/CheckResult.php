<?php

namespace WebtopUs\Admin\Diagnostics;

/**
 * The outcome of one admin:doctor check: what it looked at, and what it found.
 */
final readonly class CheckResult
{
    /**
     * @param  list<Finding>  $findings
     */
    public function __construct(
        public string $key,
        public string $section,
        public string $label,
        public array $findings,
    ) {}

    public function passed(): bool
    {
        return $this->findings === [];
    }

    public function hasErrors(): bool
    {
        return array_filter($this->findings, fn (Finding $finding): bool => $finding->severity === Severity::Error) !== [];
    }

    /**
     * @return array{key: string, section: string, label: string, passed: bool, findings: list<array{severity: string, message: string, hint: ?string, subject: ?string}>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'section' => $this->section,
            'label' => $this->label,
            'passed' => $this->passed(),
            'findings' => array_map(fn (Finding $finding): array => $finding->toArray(), $this->findings),
        ];
    }
}
