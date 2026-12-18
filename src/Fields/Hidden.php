<?php

namespace WebtopUs\Admin\Fields;

/**
 * A value the form sends without showing an input, such as one set by default() or a link's `fill[...]`.
 *
 * It is hidden, not protected: the browser sends it, so it needs rules like
 * any other field. Lists and detail pages leave it out.
 */
class Hidden extends Field
{
    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->hideFromIndex()->hideFromDetail();
    }

    public function component(): string
    {
        return 'hidden';
    }

    /**
     * Tell the form to draw no label or input for this field.
     */
    public function meta(): array
    {
        return ['hidden_input' => true];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * There is no input to open in a cell.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }
}
