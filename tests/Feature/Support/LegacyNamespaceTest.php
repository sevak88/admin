<?php

use Symfony\Component\Process\Process;
use WebtopUs\Admin\Exports\ExportWriter;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\LegacyNamespace;
use WebtopUs\Admin\Widgets\Concerns\FormatsNumbers;
use WebtopUs\Admin\Widgets\TrendUnit;

/**
 * Run PHP code in a new process with the package's autoloader, where no old name has been aliased yet.
 *
 * @return array{output: string, errors: string}
 */
function runWithFreshAutoloader(string $code): array
{
    $process = new Process([PHP_BINARY, '-r', 'require '.var_export(dirname(__DIR__, 3).'/vendor/autoload.php', true).'; '.$code]);
    $process->mustRun();

    return ['output' => $process->getOutput(), 'errors' => $process->getErrorOutput()];
}

it('aliases every class on the first old name, so old names in type declarations accept the current classes', function () {
    $result = runWithFreshAutoloader(<<<'PHP'
        set_error_handler(function (int $level, string $message): bool { echo "notice: {$message}\n"; return true; }, E_USER_DEPRECATED);
        class_exists('Sevak88\Admin\Resource');
        $policy = fn (Sevak88\Admin\Models\AdminUser $user): string => 'accepted';
        echo $policy(new WebtopUs\Admin\Models\AdminUser), "\n";
        echo (new ReflectionClass('Sevak88\Admin\Fields\Text'))->getName(), "\n";
        PHP);

    expect($result['output'])->toBe(
        "notice: Sevak88\\Admin\\Resource is deprecated. Use WebtopUs\\Admin\\Resource: the package is now webtop-us/admin. Run php artisan admin:doctor to find every old class name.\n"
        ."accepted\n"
        ."WebtopUs\\Admin\\Fields\\Text\n",
    );
});

it('aliases nothing while no old name is used', function () {
    $result = runWithFreshAutoloader(<<<'PHP'
        class_exists('WebtopUs\Admin\Resource');
        echo class_exists('Sevak88\Admin\Resource', false) ? 'aliased' : 'not aliased';
        PHP);

    expect($result['output'])->toBe('not aliased');
});

it('makes objects of the current classes pass checks against the old names', function () {
    LegacyNamespace::aliasAll();

    expect(Text::make('Title'))->toBeInstanceOf('Sevak88\Admin\Fields\Text')
        ->and((new ReflectionClass('Sevak88\Admin\Resource'))->getName())->toBe(Resource::class)
        ->and((new ReflectionClass('Sevak88\Admin\Exports\ExportWriter'))->getName())->toBe(ExportWriter::class)
        ->and((new ReflectionClass('Sevak88\Admin\Widgets\Concerns\FormatsNumbers'))->getName())->toBe(FormatsNumbers::class)
        ->and(constant('Sevak88\Admin\Widgets\TrendUnit::Day'))->toBe(TrendUnit::Day);
});

it('leaves names the package never had alone', function () {
    LegacyNamespace::aliasAll();

    expect(class_exists('Sevak88\Admin\NoSuchClass'))->toBeFalse()
        ->and(class_exists('Sevak88\Other\Resource'))->toBeFalse()
        ->and(LegacyNamespace::current('Sevak88\Admin\Fields\Text'))->toBe(Text::class)
        ->and(LegacyNamespace::current('App\Admin\PostResource'))->toBe('App\Admin\PostResource');
});
