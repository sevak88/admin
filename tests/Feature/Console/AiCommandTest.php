<?php

use Illuminate\Support\Facades\File;
use WebtopUs\Admin\Console\AiCommand;

use function Pest\Laravel\artisan;

beforeEach(fn () => removeAgentFiles());
afterEach(fn () => removeAgentFiles());

it('writes the guidelines and the skill for the chosen agent', function () {
    artisan('admin:ai', ['--agent' => ['claude']])
        ->expectsOutputToContain('Created [CLAUDE.md]')
        ->expectsOutputToContain('Created [.claude/skills/webtop-us-admin]')
        ->assertSuccessful();

    expect(File::get(base_path('CLAUDE.md')))
        ->toStartWith(AiCommand::START_MARKER)
        ->toContain(trim(File::get(AiCommand::sourcePath('guidelines/core.md'))))
        ->toContain(AiCommand::END_MARKER)
        ->and(File::get(base_path('.claude/skills/webtop-us-admin/SKILL.md')))->toBe(File::get(AiCommand::sourcePath('skills/webtop-us-admin/SKILL.md')))
        ->and(base_path('.claude/skills/webtop-us-admin/references/fields.md'))->toBeFile()
        ->and(base_path('AGENTS.md'))->not->toBeFile();
});

it('writes one instructions file once for agents that share it', function () {
    artisan('admin:ai', ['--agent' => ['agents', 'cursor', 'copilot']])->assertSuccessful();

    expect(substr_count(File::get(base_path('AGENTS.md')), AiCommand::START_MARKER))->toBe(1)
        ->and(base_path('.agents/skills/webtop-us-admin/SKILL.md'))->toBeFile()
        ->and(base_path('.cursor/skills/webtop-us-admin/SKILL.md'))->toBeFile()
        ->and(base_path('.github/skills/webtop-us-admin/SKILL.md'))->toBeFile();
});

it('writes no skill for an agent without a skills folder', function () {
    artisan('admin:ai', ['--agent' => ['gemini']])->assertSuccessful();

    expect(base_path('GEMINI.md'))->toBeFile()
        ->and(base_path('.gemini'))->not->toBeDirectory()
        ->and(base_path('.agents'))->not->toBeDirectory();
});

it('adds its section below existing text and keeps that text', function () {
    File::put(base_path('AGENTS.md'), "# My app\n\nUse tabs.\n");

    artisan('admin:ai', ['--agent' => ['agents']])
        ->expectsOutputToContain("Added the admin's section to [AGENTS.md]")
        ->assertSuccessful();

    expect(File::get(base_path('AGENTS.md')))
        ->toStartWith("# My app\n\nUse tabs.\n\n".AiCommand::START_MARKER)
        ->toEndWith(AiCommand::END_MARKER."\n");
});

it('replaces only its own section on a repeat run', function () {
    File::put(base_path('AGENTS.md'), "# Before\n\n".AiCommand::START_MARKER."\nold text\n".AiCommand::END_MARKER."\n\n# After\n");

    artisan('admin:ai', ['--agent' => ['agents']])
        ->expectsOutputToContain("Updated the admin's section in [AGENTS.md]")
        ->assertSuccessful();

    $content = File::get(base_path('AGENTS.md'));

    expect($content)->toStartWith("# Before\n\n".AiCommand::START_MARKER)
        ->toEndWith(AiCommand::END_MARKER."\n\n# After\n")
        ->not->toContain('old text')
        ->and(substr_count($content, AiCommand::START_MARKER))->toBe(1);

    artisan('admin:ai', ['--agent' => ['agents']])
        ->expectsOutputToContain('[AGENTS.md] is up to date')
        ->assertSuccessful();

    expect(File::get(base_path('AGENTS.md')))->toBe($content);
});

it('replaces an earlier copy of the skill whole', function () {
    File::ensureDirectoryExists(base_path('.claude/skills/webtop-us-admin/references'));
    File::put(base_path('.claude/skills/webtop-us-admin/references/removed.md'), 'stale');
    File::ensureDirectoryExists(base_path('.claude/skills/other'));
    File::put(base_path('.claude/skills/other/SKILL.md'), 'kept');

    artisan('admin:ai', ['--agent' => ['claude']])
        ->expectsOutputToContain('Replaced [.claude/skills/webtop-us-admin]')
        ->assertSuccessful();

    expect(base_path('.claude/skills/webtop-us-admin/references/removed.md'))->not->toBeFile()
        ->and(base_path('.claude/skills/webtop-us-admin/SKILL.md'))->toBeFile()
        ->and(File::get(base_path('.claude/skills/other/SKILL.md')))->toBe('kept');
});

it('leaves a file with a stray marker alone and fails', function () {
    File::put(base_path('AGENTS.md'), "# Mine\n".AiCommand::START_MARKER."\nno end\n");

    artisan('admin:ai', ['--agent' => ['agents']])
        ->expectsOutputToContain('has only one of the admin\'s section markers')
        ->assertFailed();

    expect(File::get(base_path('AGENTS.md')))->toBe("# Mine\n".AiCommand::START_MARKER."\nno end\n");
});

it('refuses an unknown agent and writes nothing', function () {
    artisan('admin:ai', ['--agent' => ['claude', 'vim']])
        ->expectsOutputToContain('Unknown agent [vim]')
        ->assertFailed();

    expect(base_path('CLAUDE.md'))->not->toBeFile();
});

it('sets up the agents the project already uses when not interactive', function () {
    File::put(base_path('CLAUDE.md'), "# Notes\n");
    File::ensureDirectoryExists(base_path('.cursor'));

    artisan('admin:ai', ['--no-interaction' => true])->assertSuccessful();

    expect(File::get(base_path('CLAUDE.md')))->toContain(AiCommand::START_MARKER)
        ->and(File::get(base_path('AGENTS.md')))->toContain(AiCommand::START_MARKER)
        ->and(base_path('.claude/skills/webtop-us-admin/SKILL.md'))->toBeFile()
        ->and(base_path('.cursor/skills/webtop-us-admin/SKILL.md'))->toBeFile()
        ->and(base_path('.agents'))->not->toBeDirectory();
});

it('sets up AGENTS.md agents when the project uses none yet', function () {
    artisan('admin:ai', ['--no-interaction' => true])->assertSuccessful();

    expect(base_path('AGENTS.md'))->toBeFile()
        ->and(base_path('.agents/skills/webtop-us-admin/SKILL.md'))->toBeFile()
        ->and(base_path('CLAUDE.md'))->not->toBeFile();
});

it('asks which agents to set up, starting from the ones it found', function () {
    File::ensureDirectoryExists(base_path('.junie'));

    artisan('admin:ai')
        ->expectsChoice('Which AI agents does this project use?', ['junie', 'kiro'], array_map(fn (array $agent): string => $agent['label'], AiCommand::AGENTS))
        ->assertSuccessful();

    expect(base_path('.junie/skills/webtop-us-admin/SKILL.md'))->toBeFile()
        ->and(base_path('.kiro/skills/webtop-us-admin/SKILL.md'))->toBeFile()
        ->and(base_path('AGENTS.md'))->toBeFile();
});

it('replaces the section written before the package became webtop-us/admin', function () {
    File::put(base_path('AGENTS.md'), "# Before\n\n".AiCommand::LEGACY_MARKERS[0]."\nold text\n".AiCommand::LEGACY_MARKERS[1]."\n\n# After\n");

    artisan('admin:ai', ['--agent' => ['agents']])
        ->expectsOutputToContain("Updated the admin's section in [AGENTS.md]")
        ->assertSuccessful();

    expect(File::get(base_path('AGENTS.md')))
        ->toStartWith("# Before\n\n".AiCommand::START_MARKER)
        ->toEndWith(AiCommand::END_MARKER."\n\n# After\n")
        ->not->toContain('old text')
        ->not->toContain(AiCommand::LEGACY_MARKERS[0]);
});

it('replaces the skill folder from before the package became webtop-us/admin', function () {
    File::ensureDirectoryExists(base_path('.claude/skills/'.AiCommand::LEGACY_SKILL));
    File::put(base_path('.claude/skills/'.AiCommand::LEGACY_SKILL.'/SKILL.md'), 'the old skill');

    expect(AiCommand::installedAgents(app('files')))->toBe(['claude']);

    artisan('admin:ai', ['--no-interaction' => true])
        ->expectsOutputToContain('Removed [.claude/skills/'.AiCommand::LEGACY_SKILL.']')
        ->assertSuccessful();

    expect(base_path('.claude/skills/'.AiCommand::LEGACY_SKILL))->not->toBeDirectory()
        ->and(base_path('.claude/skills/'.AiCommand::SKILL.'/SKILL.md'))->toBeFile();
});
