<?php

namespace WebtopUs\Admin\Fields;

class Phone extends Field
{
    /** An optional +, then 3 to 15 digits with spaces, dots, dashes, slashes or brackets between them, and an optional extension. */
    public const PATTERN = '/^\+?(?=(?:[^0-9x]*[0-9]){3,15}[^0-9]*(?:x|$))[0-9 ().\/-]+(?:(?:x|ext\.?) ?[0-9]{1,6})?$/Di';

    public function component(): string
    {
        return 'phone';
    }

    protected function typeRules(): array
    {
        return ['string', 'regex:'.self::PATTERN];
    }

    /**
     * One number per record, so it is never stored per locale.
     */
    protected function supportsTranslations(): bool
    {
        return false;
    }
}
