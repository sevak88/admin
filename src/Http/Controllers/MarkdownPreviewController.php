<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Fields\Markdown;
use WebtopUs\Admin\Support\MarkdownRenderer;

class MarkdownPreviewController
{
    /**
     * Render what is typed in a Markdown field. Nothing is stored or read, so it needs no more than the admin itself.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'markdown' => ['nullable', 'string', 'max:'.Markdown::MAX_LENGTH],
            'images' => ['boolean'],
        ]);

        return new JsonResponse(['data' => ['html' => MarkdownRenderer::render($validated['markdown'] ?? null, $request->boolean('images'))]]);
    }
}
