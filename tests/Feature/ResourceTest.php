<?php

use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

/**
 * Make a Post resource with its own page sizes.
 *
 * @param  array<int, mixed>  $options
 */
function resourceWithPageSizes(mixed $perPage, array $options): Resource
{
    return new class($perPage, $options) extends Resource
    {
        /**
         * @param  array<int, mixed>  $options
         */
        public function __construct(private mixed $size, private array $options) {}

        public static function model(): string
        {
            return Post::class;
        }

        public function fields(): array
        {
            return [];
        }

        public function perPage(): int
        {
            /** @var int */
            return $this->size;
        }

        public function perPageOptions(): array
        {
            /** @var array<int, int> */
            return $this->options;
        }
    };
}

describe('page sizes', function () {
    it('reads the default size and the options from the config', function () {
        config(['admin.pagination' => ['per_page' => 50, 'per_page_options' => [20, 50, 200]]]);
        $resource = new PostResource;

        expect($resource->perPage())->toBe(50)
            ->and($resource->pageSizes())->toBe([20, 50, 200]);
    });

    it('adds the default size to the options, in order and without repeats', function () {
        expect(resourceWithPageSizes(30, [100, 10, 10, 50])->pageSizes())->toBe([10, 30, 50, 100]);
    });

    it('accepts sizes written as text, as an env value would be', function () {
        config(['admin.pagination' => ['per_page' => '15', 'per_page_options' => ['15', '30']]]);

        expect((new PostResource)->pageSizes())->toBe([15, 30]);
    });

    it('allows a resource with only its default size', function () {
        expect(resourceWithPageSizes(25, [])->pageSizes())->toBe([25]);
    });

    it('refuses a size that is not a whole number of 1 or more', function (mixed $perPage, array $options) {
        resourceWithPageSizes($perPage, $options)->pageSizes();
    })->with([
        'zero default' => [0, [10]],
        'negative option' => [25, [-10]],
        'fractional option' => [25, [12.5]],
        'text option' => [25, ['all']],
    ])->throws(LogicException::class, 'must give whole numbers of 1 or more');
});
