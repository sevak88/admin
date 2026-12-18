<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use WebtopUs\Admin\Console\AiCommand;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\Permissions;
use WebtopUs\Admin\Filters\Filter;
use WebtopUs\Admin\Widgets\Widget;

/**
 * Every file the package ships for AI agents, keyed by its path inside resources/boost.
 *
 * @return array<string, string>
 */
function agentFiles(): array
{
    $root = AiCommand::sourcePath('');
    $files = [];

    foreach (File::allFiles($root) as $file) {
        $files[Str::after($file->getPathname(), $root)] = $file->getContents();
    }

    return $files;
}

/**
 * The concrete classes in a package folder that extend the given base.
 *
 * @param  class-string  $base
 * @return list<string>
 */
function concreteClassesIn(string $folder, string $namespace, string $base): array
{
    $names = [];

    foreach (File::files(dirname(__DIR__, 2)."/src/{$folder}") as $file) {
        $class = $namespace.'\\'.$file->getBasename('.php');

        if (class_exists($class) && is_subclass_of($class, $base) && ! (new ReflectionClass($class))->isAbstract()) {
            $names[] = class_basename($class);
        }
    }

    return $names;
}

it('ships guidelines and a skill whose name matches its folder', function () {
    $skill = File::get(AiCommand::sourcePath('skills/'.AiCommand::SKILL.'/SKILL.md'));

    expect(AiCommand::sourcePath('guidelines/core.md'))->toBeFile()
        ->and($skill)->toStartWith("---\nname: ".AiCommand::SKILL."\ndescription: ")
        ->and(Str::between($skill, 'description: ', "\n"))->not->toBeEmpty();
});

it('never mentions the private repository or its folders', function () {
    foreach (agentFiles() as $path => $content) {
        foreach (['ai-docs', 'admin-app', 'Ember Roasters'] as $privateName) {
            expect(str_contains($content, $privateName))->toBeFalse("{$path} names {$privateName}");
        }

        expect(preg_match('~\]\((?!https?://|(?:references/)?[a-z-]+\.md)~', $content))->toBe(0, "{$path} links somewhere outside the skill or the web");
    }
});

it('links only to pages and headings that exist', function () {
    $files = agentFiles();

    foreach ($files as $path => $content) {
        preg_match_all('~\]\(((?:references/)?[a-z-]+\.md)(?:#([a-z0-9-]+))?\)~', $content, $links, PREG_SET_ORDER);

        foreach ($links as $link) {
            $target = dirname($path).'/'.$link[1];

            expect(array_key_exists($target, $files))->toBeTrue("{$path} links to missing {$link[1]}");

            if (isset($link[2])) {
                preg_match_all('/^#{2,3} (.+)$/m', $files[$target], $headings);

                $slugs = array_map(fn (string $heading): string => Str::slug($heading), $headings[1]);

                expect(in_array($link[2], $slugs, true))->toBeTrue("{$path} links to missing heading {$link[1]}#{$link[2]}");
            }
        }
    }
});

it('describes every config key', function () {
    $skill = implode("\n", array_filter(agentFiles(), fn (string $path): bool => str_starts_with($path, 'skills/'), ARRAY_FILTER_USE_KEY));

    $keys = [];
    $collect = function (array $settings, string $prefix) use (&$collect, &$keys): void {
        foreach ($settings as $key => $value) {
            $path = $prefix.$key;

            if (is_array($value) && $value !== [] && ! array_is_list($value) && ! in_array($path, ['locales', 'content_locales'], true)) {
                $collect($value, "{$path}.");
            } else {
                $keys[] = $path;
            }
        }
    };
    $collect(require dirname(__DIR__, 2).'/config/admin.php', '');

    expect($keys)->not->toBeEmpty();

    foreach ($keys as $key) {
        expect(str_contains($skill, "`{$key}`"))->toBeTrue("The skill does not describe the config key {$key}");
    }
});

it('lists every window.Admin member', function () {
    $customising = agentFiles()['skills/'.AiCommand::SKILL.'/references/customising.md'];

    preg_match('/^window\.Admin = \{\n(.*?)^\};/ms', File::get(dirname(__DIR__, 2).'/resources/js/app.ts'), $block);
    preg_match_all('/^\s+(\w+)\s*[,:]/m', $block[1] ?? '', $members);

    expect($members[1])->not->toBeEmpty();

    foreach ($members[1] as $member) {
        expect(preg_match('/`'.$member.'(`|\()/', $customising))->toBe(1, "customising.md does not list window.Admin.{$member}");
    }
});

it('covers every field, filter and widget class', function () {
    $skill = implode("\n", array_filter(agentFiles(), fn (string $path): bool => str_starts_with($path, 'skills/'), ARRAY_FILTER_USE_KEY));

    $classes = [
        ...array_diff(concreteClassesIn('Fields', 'WebtopUs\Admin\Fields', Field::class), [class_basename(Permissions::class)]),
        ...concreteClassesIn('Filters', 'WebtopUs\Admin\Filters', Filter::class),
        ...concreteClassesIn('Widgets', 'WebtopUs\Admin\Widgets', Widget::class),
    ];

    expect($classes)->not->toBeEmpty();

    foreach ($classes as $class) {
        expect(str_contains($skill, "`{$class}`"))->toBeTrue("The skill does not mention {$class}");
    }
});
