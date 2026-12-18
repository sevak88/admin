<?php

namespace WebtopUs\Admin\Fields;

class Textarea extends Field
{
    private int $rows = 5;

    /**
     * Long text would crowd the list, so it starts hidden there.
     */
    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->hideFromIndex();
    }

    public function component(): string
    {
        return 'textarea';
    }

    public function rows(int $rows): static
    {
        $this->rows = $rows;

        return $this;
    }

    public function meta(): array
    {
        return ['rows' => $this->rows];
    }
}
