<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

use function Laravel\Prompts\multiselect;

/**
 * Give the host's AI coding agents the package's guidelines and skill.
 *
 * The files in resources/boost are the only source. Laravel Boost reads them by
 * itself, and this command writes the same files where other agents look: a
 * marked section in each agent's instructions file, and a copy of the skill
 * folder. Running it again replaces only that section and that folder.
 */
class AiCommand extends Command
{
    /** The skill folder's name, also its name in SKILL.md. */
    public const SKILL = 'webtop-us-admin';

    public const START_MARKER = '<!-- webtop-us/admin:start -->';

    public const END_MARKER = '<!-- webtop-us/admin:end -->';

    /** The skill's folder before the package was renamed from sevak88/admin, replaced by the current one. */
    public const LEGACY_SKILL = 'sevak88-admin';

    /** The section's markers before the rename, so an old section is replaced instead of kept next to the new one. */
    public const LEGACY_MARKERS = ['<!-- sevak88/admin:start -->', '<!-- sevak88/admin:end -->'];

    /**
     * Agents this command can set up, with the instructions file each reads and its project skills folder.
     *
     * @var array<string, array{label: string, guidelines: string, skills: ?string, detect: list<string>}>
     */
    public const AGENTS = [
        'agents' => ['label' => 'AGENTS.md agents: Codex, OpenCode, Amp, Zed and others', 'guidelines' => 'AGENTS.md', 'skills' => '.agents/skills', 'detect' => ['AGENTS.md', '.agents', '.codex']],
        'claude' => ['label' => 'Claude Code', 'guidelines' => 'CLAUDE.md', 'skills' => '.claude/skills', 'detect' => ['CLAUDE.md', '.claude']],
        'copilot' => ['label' => 'GitHub Copilot', 'guidelines' => 'AGENTS.md', 'skills' => '.github/skills', 'detect' => ['.github/copilot-instructions.md', '.github/skills']],
        'cursor' => ['label' => 'Cursor', 'guidelines' => 'AGENTS.md', 'skills' => '.cursor/skills', 'detect' => ['.cursor', '.cursorrules']],
        'gemini' => ['label' => 'Gemini CLI', 'guidelines' => 'GEMINI.md', 'skills' => null, 'detect' => ['GEMINI.md', '.gemini']],
        'junie' => ['label' => 'Junie', 'guidelines' => 'AGENTS.md', 'skills' => '.junie/skills', 'detect' => ['.junie']],
        'kiro' => ['label' => 'Kiro', 'guidelines' => 'AGENTS.md', 'skills' => '.kiro/skills', 'detect' => ['.kiro']],
    ];

    /** @var string */
    protected $signature = 'admin:ai
                            {--agent=* : Agents to set up: agents, claude, copilot, cursor, gemini, junie or kiro}';

    /** @var string */
    protected $description = "Add the admin's guidelines and skill for AI coding agents";

    public function handle(Filesystem $files): int
    {
        $agents = $this->chosenAgents($files);

        if ($agents === null) {
            return self::FAILURE;
        }

        if ($agents === []) {
            $this->components->warn('No agent chosen. Nothing was written.');

            return self::SUCCESS;
        }

        if (class_exists('Laravel\Boost\BoostServiceProvider')) {
            $this->components->warn('Laravel Boost is installed and already adds these guidelines and the skill with php artisan boost:update. Use this command only for agents Boost does not set up, or you will have them twice.');
        }

        $section = self::section($files);
        $failed = false;

        foreach (array_unique(array_map(fn (string $agent): string => self::AGENTS[$agent]['guidelines'], $agents)) as $guidelinesFile) {
            $failed = ! $this->writeGuidelines($files, $guidelinesFile, $section) || $failed;
        }

        foreach (array_unique(array_filter(array_map(fn (string $agent): ?string => self::AGENTS[$agent]['skills'], $agents))) as $skillsFolder) {
            $this->writeSkill($files, $skillsFolder);
        }

        $this->components->info('Run php artisan admin:ai again after updating the package, to refresh these files.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The agents from --agent, a prompt, or the ones the project already uses.
     *
     * @return list<string>|null Null when --agent names an unknown agent.
     */
    private function chosenAgents(Filesystem $files): ?array
    {
        $requested = array_values(array_filter(array_map(fn (?string $agent): string => strtolower(trim($agent ?? '')), (array) $this->option('agent'))));

        if ($requested !== []) {
            $unknown = array_diff($requested, array_keys(self::AGENTS));

            if ($unknown !== []) {
                $this->components->error('Unknown agent ['.implode(', ', $unknown).']. Use '.implode(', ', array_keys(self::AGENTS)).'.');

                return null;
            }

            return array_values(array_unique($requested));
        }

        $detected = self::detectedAgents($files) ?: ['agents'];

        if (! $this->input->isInteractive()) {
            return $detected;
        }

        $chosen = multiselect(
            label: 'Which AI agents does this project use?',
            options: array_map(fn (array $agent): string => $agent['label'], self::AGENTS),
            default: $detected,
            hint: 'Space selects, Enter continues.',
        );

        return array_values(array_filter($chosen, 'is_string'));
    }

    /**
     * The agents whose files the project already has.
     *
     * @return list<string>
     */
    public static function detectedAgents(Filesystem $files): array
    {
        return array_keys(array_filter(
            self::AGENTS,
            fn (array $agent): bool => array_filter($agent['detect'], fn (string $path): bool => $files->exists(base_path($path))) !== [],
        ));
    }

    /**
     * The agents this command set up before: their copy of the skill exists, or, without a skills folder, their instructions file has the section.
     *
     * @return list<string>
     */
    public static function installedAgents(Filesystem $files): array
    {
        return array_keys(array_filter(self::AGENTS, function (array $agent) use ($files): bool {
            if ($agent['skills'] !== null) {
                return $files->isDirectory(base_path($agent['skills'].'/'.self::SKILL))
                    || $files->isDirectory(base_path($agent['skills'].'/'.self::LEGACY_SKILL));
            }

            $guidelines = base_path($agent['guidelines']);

            if (! $files->exists($guidelines)) {
                return false;
            }

            $content = $files->get($guidelines);

            return str_contains($content, self::START_MARKER) || str_contains($content, self::LEGACY_MARKERS[0]);
        }));
    }

    /**
     * The marked section added to instructions files.
     */
    public static function section(Filesystem $files): string
    {
        $guidelines = trim($files->get(self::sourcePath('guidelines/core.md')));

        return self::START_MARKER."\n"
            ."<!-- Written by php artisan admin:ai, which replaces everything up to the end marker. -->\n\n"
            .$guidelines."\n\n"
            .self::END_MARKER;
    }

    /**
     * Add the section to an instructions file, or replace the one already there.
     */
    private function writeGuidelines(Filesystem $files, string $relativePath, string $section): bool
    {
        $path = base_path($relativePath);

        if (! $files->exists($path)) {
            $files->put($path, $section."\n");
            $this->components->info("Created [{$relativePath}].");

            return true;
        }

        $content = $files->get($path);
        [$startMarker, $endMarker] = str_contains($content, self::START_MARKER) || ! str_contains($content, self::LEGACY_MARKERS[0])
            ? [self::START_MARKER, self::END_MARKER]
            : self::LEGACY_MARKERS;
        $start = strpos($content, $startMarker);
        $end = strpos($content, $endMarker);

        if ($start === false && $end === false) {
            $files->put($path, rtrim($content)."\n\n".$section."\n");
            $this->components->info("Added the admin's section to [{$relativePath}].");

            return true;
        }

        if ($start === false || $end === false || $end < $start) {
            $this->components->error("[{$relativePath}] has only one of the admin's section markers, so it was left alone. Remove the stray marker and run the command again.");

            return false;
        }

        $updated = substr($content, 0, $start).$section.substr($content, $end + strlen($endMarker));

        if ($updated === $content) {
            $this->components->info("[{$relativePath}] is up to date.");

            return true;
        }

        $files->put($path, $updated);
        $this->components->info("Updated the admin's section in [{$relativePath}].");

        return true;
    }

    /**
     * Copy the skill folder into a skills folder, replacing an earlier copy whole.
     */
    private function writeSkill(Filesystem $files, string $skillsFolder): void
    {
        $relativePath = "{$skillsFolder}/".self::SKILL;
        $target = base_path($relativePath);
        $existed = $files->isDirectory($target);

        $files->deleteDirectory($target);
        $files->copyDirectory(self::sourcePath('skills/'.self::SKILL), $target);

        $this->components->info(($existed ? 'Replaced' : 'Created')." [{$relativePath}].");

        $legacyPath = "{$skillsFolder}/".self::LEGACY_SKILL;

        if ($files->isDirectory(base_path($legacyPath))) {
            $files->deleteDirectory(base_path($legacyPath));
            $this->components->info("Removed [{$legacyPath}], the skill's name before the package became webtop-us/admin.");
        }
    }

    /**
     * A path inside the package's resources/boost folder.
     */
    public static function sourcePath(string $path): string
    {
        return dirname(__DIR__, 2).'/resources/boost/'.ltrim($path, '/');
    }
}
