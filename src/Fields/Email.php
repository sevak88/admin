<?php

namespace WebtopUs\Admin\Fields;

class Email extends Field
{
    public function component(): string
    {
        return 'email';
    }

    protected function typeRules(): array
    {
        return ['string', 'email'];
    }

    /**
     * One address per record, so it is never stored per locale.
     */
    protected function supportsTranslations(): bool
    {
        return false;
    }
}
