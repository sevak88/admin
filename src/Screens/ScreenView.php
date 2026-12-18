<?php

namespace WebtopUs\Admin\Screens;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The host's own view for one screen: a Vue component of the resources/admin build, or a Blade view.
 */
final readonly class ScreenView
{
    private function __construct(
        /** A Vue view's path below resources/admin/views without .vue, or a Blade view's name. */
        public string $name,
        public bool $isVue,
    ) {}

    /**
     * Read a path from Resource::views(). One ending in .vue is a Vue component, and anything else is a Blade view.
     *
     * The folder each kind lives in may be written out, so a path copied from an editor works.
     */
    public static function from(string $path): self
    {
        $isVue = str_ends_with($path, '.vue');

        $name = $isVue
            ? Str::of($path)->chopStart('resources/admin/views/')->chopEnd('.vue')->toString()
            : Str::of($path)->chopStart('resources/views/')->chopEnd('.blade.php')->toString();

        if ($name === '') {
            throw new InvalidArgumentException("[{$path}] does not name a view.");
        }

        return new self($name, $isVue);
    }

    /**
     * The file a Vue view is built from.
     */
    public function componentPath(): string
    {
        return resource_path("admin/views/{$this->name}.vue");
    }

    /**
     * What the browser needs: the component to draw, or that the server renders the screen.
     *
     * @return array{type: 'vue'|'blade', name: string|null}
     */
    public function toDefinition(): array
    {
        return $this->isVue
            ? ['type' => 'vue', 'name' => "{$this->name}.vue"]
            : ['type' => 'blade', 'name' => null];
    }
}
