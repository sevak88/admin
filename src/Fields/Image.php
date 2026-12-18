<?php

namespace WebtopUs\Admin\Fields;

/**
 * A file field that only accepts images, and shows a preview.
 */
class Image extends File
{
    public function meta(): array
    {
        return [
            ...parent::meta(),
            'accept' => $this->accept() ?? 'image/*',
            'image' => true,
        ];
    }

    protected function fileTypeRules(): array
    {
        return ['image'];
    }
}
