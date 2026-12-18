<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use WebtopUs\Admin\Exports\Export;
use WebtopUs\Admin\Exports\ExportFormat;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\HasMany;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\ExportPostResource;
use WebtopUs\Admin\Tests\Fixtures\ExportProductResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    configureCatalog();
    Admin::resources([ExportProductResource::class]);
    ExportProductResource::reset();
    actingAs(User::named('viewer'), 'admin');
});

afterEach(function () {
    ExportProductResource::reset();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function exportedProduct(string $name, array $attributes = []): Product
{
    return Product::query()->create(['name' => $name, 'in_stock' => false, ...$attributes]);
}

/**
 * @param  array<string, mixed>  $query
 */
function requestExport(array $query = [], string $resource = 'export-products'): TestResponse
{
    return getJson(route('admin.api.export', [$resource, 'format' => 'csv', 'scope' => 'all', ...$query]));
}

/**
 * Read the downloaded file, and remove it, because the test never sends the response.
 */
function exportedContent(TestResponse $response): string
{
    $file = $response->assertOk()->baseResponse;

    expect($file)->toBeInstanceOf(BinaryFileResponse::class);

    /** @var BinaryFileResponse $file */
    $path = $file->getFile()->getPathname();
    $content = (string) file_get_contents($path);
    @unlink($path);

    return $content;
}

/**
 * @return list<list<string>>
 */
function exportedCsvRows(TestResponse $response): array
{
    $content = exportedContent($response);

    expect(str_starts_with($content, "\u{FEFF}"))->toBeTrue();

    $handle = fopen('php://memory', 'r+');
    fwrite($handle, substr($content, 3));
    rewind($handle);

    $rows = [];

    while (($row = fgetcsv($handle, escape: '')) !== false) {
        $rows[] = $row;
    }

    fclose($handle);

    return $rows;
}

/**
 * Read the first sheet of a downloaded workbook into rows of [value, type, style] per column letter.
 *
 * @return array{name: string, rows: list<array<string, array{value: string, type: string, style: string}>>}
 */
function exportedWorkbook(TestResponse $response): array
{
    $path = tempnam(sys_get_temp_dir(), 'admin-export-test-');
    file_put_contents($path, exportedContent($response));

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $sheet = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
    $workbook = simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
    expect($zip->getFromName('[Content_Types].xml'))->toBeString()
        ->and($zip->getFromName('xl/styles.xml'))->toBeString();
    $zip->close();
    unlink($path);

    $rows = [];

    foreach ($sheet->sheetData->row as $row) {
        $cells = [];

        foreach ($row->c as $cell) {
            $column = preg_replace('/\d+/', '', (string) $cell['r']);
            $cells[$column] = [
                'value' => isset($cell->is) ? (string) $cell->is->t : (string) $cell->v,
                'type' => (string) $cell['t'],
                'style' => (string) $cell['s'],
            ];
        }

        $rows[] = $cells;
    }

    return ['name' => (string) $workbook->sheets->sheet['name'], 'rows' => $rows];
}

describe('definitions', function () {
    it('has no export by default', function () {
        getJson(route('admin.api.resources.show', 'posts'))
            ->assertOk()
            ->assertJsonPath('data.export', null);
    });

    it('describes the formats and the row limit', function () {
        getJson(route('admin.api.resources.show', 'export-products'))
            ->assertOk()
            ->assertJsonPath('data.export', [
                'formats' => [['key' => 'csv', 'label' => 'CSV'], ['key' => 'xlsx', 'label' => 'Excel (XLSX)']],
                'max_rows' => 10000,
            ]);
    });

    it('offers only the formats and limit the resource sets', function () {
        config()->set('admin.export.max_rows', 500);
        ExportProductResource::$usesDefaultExport = false;
        ExportProductResource::$export = Export::make()->formats(ExportFormat::Xlsx);

        getJson(route('admin.api.resources.show', 'export-products'))
            ->assertJsonPath('data.export.formats.*.key', ['xlsx'])
            ->assertJsonPath('data.export.max_rows', 500);

        ExportProductResource::$export = Export::make()->maxRows(20);

        getJson(route('admin.api.resources.show', 'export-products'))->assertJsonPath('data.export.max_rows', 20);
    });

    it('leaves the export out for admins canRun() refuses', function () {
        ExportProductResource::$usesDefaultExport = false;
        ExportProductResource::$export = Export::make()->canRun(fn (User $user): bool => $user->isEditor());

        getJson(route('admin.api.resources.show', 'export-products'))->assertJsonPath('data.export', null);
    });
});

describe('access', function () {
    it('refuses guests', function () {
        auth('admin')->logout();

        requestExport()->assertUnauthorized();
    });

    it('refuses admins who fail the gate', function () {
        actingAs(User::named('outsider'), 'admin');

        requestExport()->assertForbidden();
    });

    it('returns 404 for a resource without an export', function () {
        requestExport(resource: 'posts')->assertNotFound();
    });

    it('returns 404 for admins canRun() refuses', function () {
        ExportProductResource::$usesDefaultExport = false;
        ExportProductResource::$export = Export::make()->canRun(fn (User $user): bool => $user->isEditor());

        requestExport()->assertNotFound();

        actingAs(User::named('editor'), 'admin');

        requestExport()->assertOk();
    });

    it('refuses formats the resource does not offer, and unknown scopes', function () {
        ExportProductResource::$usesDefaultExport = false;
        ExportProductResource::$export = Export::make()->formats(ExportFormat::Csv);

        requestExport(['format' => 'xlsx'])->assertUnprocessable()->assertJsonValidationErrors('format');
        requestExport(['format' => 'pdf'])->assertUnprocessable()->assertJsonValidationErrors('format');
        requestExport(['scope' => 'everything'])->assertUnprocessable()->assertJsonValidationErrors('scope');
        requestExport(['scope' => null])->assertUnprocessable()->assertJsonValidationErrors('scope');
    });

    it('refuses sort columns, page sizes and filters the list refuses', function () {
        requestExport(['sort' => 'description'])->assertUnprocessable()->assertJsonValidationErrors('sort');
        requestExport(['scope' => 'visible', 'per_page' => 7])->assertUnprocessable()->assertJsonValidationErrors('per_page');
        requestExport(['filters' => ['unknown' => '1']])->assertUnprocessable()->assertJsonValidationErrors('filters');
    });
});

describe('rows', function () {
    it('exports the visible page with the list page size and sort', function () {
        foreach (range(1, 12) as $number) {
            exportedProduct(sprintf('Product %02d', $number));
        }

        $rows = exportedCsvRows(requestExport(['scope' => 'visible', 'per_page' => 10, 'page' => 2, 'sort' => 'name', 'direction' => 'desc']));

        expect(array_column(array_slice($rows, 1), 0))->toBe(['Product 02', 'Product 01']);
    });

    it('exports every record matching the search and filters, in the list order', function () {
        exportedProduct('Lamp', ['in_stock' => true]);
        exportedProduct('Lantern', ['in_stock' => true]);
        exportedProduct('Ladder', ['in_stock' => false]);
        exportedProduct('Table', ['in_stock' => true]);

        $rows = exportedCsvRows(requestExport(['search' => 'La', 'filters' => ['in_stock' => '1'], 'sort' => 'name', 'page' => 5]));

        expect(array_column(array_slice($rows, 1), 0))->toBe(['Lamp', 'Lantern']);
    });

    it('exports only records in the resource query, with the list columns', function () {
        Admin::resources([ExportPostResource::class]);
        Post::factory()->create(['title' => 'Shown', 'views' => 3]);
        Post::factory()->create(['title' => 'Archived', 'is_archived' => true]);

        expect(exportedCsvRows(requestExport(resource: 'exported-posts')))->toBe([['Title', 'Views'], ['Shown', '3']]);
    });

    it('refuses to export all when the matches pass the limit, but still exports the visible page', function () {
        ExportProductResource::$usesDefaultExport = false;
        ExportProductResource::$export = Export::make()->maxRows(2);

        foreach (['One', 'Two', 'Three'] as $name) {
            exportedProduct($name);
        }

        requestExport()
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['scope' => 'There are 3 records to export, and the limit is 2.']);

        expect(exportedCsvRows(requestExport(['scope' => 'visible'])))->toHaveCount(4)
            ->and(exportedCsvRows(requestExport(['search' => 'T'])))->toHaveCount(3);
    });

    it('exports a header row alone when nothing matches', function () {
        expect(exportedCsvRows(requestExport()))->toBe([['Name', 'Price', 'In Stock', 'Status', 'Released On', 'Category', 'Notes']]);
    });
});

describe('columns', function () {
    it('uses the list columns when none are given, leaving out fields that cannot be exported', function () {
        $resource = new class extends PostResource
        {
            public function fields(): array
            {
                return [...parent::fields(), Password::make('Draft Password', 'internal_notes')];
            }
        };

        expect(array_map(fn ($field) => $field->attribute, Export::make()->columnsFor($resource)))->toBe(['title', 'views']);
    });

    it('throws for a column that names no field', function () {
        Export::make()->columns(['title', 'missing'])->columnsFor(new PostResource);
    })->throws(LogicException::class, 'exports the [missing] column, but no field in fields() or columns() has that attribute.');

    it('finds a column declared only in columns()', function () {
        $resource = new class extends PostResource
        {
            public function columns(): array
            {
                return [Number::make('Id')];
            }
        };

        $columns = Export::make()->columns(['id', 'title'])->columnsFor($resource);

        expect(array_map(fn ($field) => $field::class, $columns))->toBe([Number::class, Text::class]);
    });

    it('throws for a column that cannot be exported', function () {
        Export::make()->columns([Password::make('Secret', 'internal_notes')])->columnsFor(new PostResource);
    })->throws(LogicException::class, 'cannot be exported.');

    it('throws for a relationship list column', function () {
        Export::make()->columns([HasMany::make('Products')])->columnsFor(new PostResource);
    })->throws(LogicException::class, 'cannot be exported.');

    it('throws for a column listed twice', function () {
        Export::make()->columns(['title', 'title'])->columnsFor(new PostResource);
    })->throws(LogicException::class, 'exports the [title] column more than once.');

    it('refuses an empty column list, no formats, a row limit below 1 and an unusable file name', function (string $option) {
        match ($option) {
            'columns' => Export::make()->columns([]),
            'formats' => Export::make()->formats(),
            'limit' => Export::make()->maxRows(0),
            'file name' => Export::make()->filename('../'),
        };
    })->with(['columns', 'formats', 'limit', 'file name'])->throws(InvalidArgumentException::class);
});

describe('files', function () {
    it('writes CSV with option text, yes or no, related titles and numbers', function () {
        travelTo(now()->setDate(2026, 11, 18)->setTime(14, 30, 5));
        $category = Category::query()->create(['name' => 'Lighting']);
        exportedProduct('Lamp', [
            'price' => '12.50',
            'in_stock' => true,
            'status' => 'live',
            'released_on' => '2026-01-05',
            'category_id' => $category->getKey(),
            'description' => "Bright,\n\"warm\" light",
        ]);
        exportedProduct('Stool');

        $response = requestExport(['sort' => 'name']);

        expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
            ->and($response->headers->get('Content-Disposition'))->toContain('export-products-2026-11-18-143005.csv')
            ->and(exportedCsvRows($response))->toBe([
                ['Name', 'Price', 'In Stock', 'Status', 'Released On', 'Category', 'Notes'],
                ['Lamp', '12.5', 'Yes', 'Live', '2026-01-05', 'Lighting', "Bright,\n\"warm\" light"],
                ['Stool', '', 'No', '', '', '', ''],
            ]);
    });

    it('quotes text that a spreadsheet would run as a formula', function () {
        exportedProduct('=HYPERLINK("http://evil.test")', ['description' => '-1+2']);
        exportedProduct('@SUM(A1)', ['price' => '-5', 'description' => '+cmd']);

        $rows = exportedCsvRows(requestExport(['sort' => 'name']));

        expect(array_slice($rows, 1))->toBe([
            ["'=HYPERLINK(\"http://evil.test\")", '', 'No', '', '', '', "'-1+2"],
            ["'@SUM(A1)", '-5', 'No', '', '', '', "'+cmd"],
        ]);
    });

    it('names the file from filename()', function () {
        ExportProductResource::$usesDefaultExport = false;
        ExportProductResource::$export = Export::make()->filename('Shop products!');

        expect(requestExport()->headers->get('Content-Disposition'))->toMatch('/filename=Shop-products-\d{4}-\d{2}-\d{2}-\d{6}\.csv/');
        exportedContent(requestExport());
    });

    it('writes an Excel workbook with a bold header, numbers and inline text', function () {
        exportedProduct('=1+1', ['price' => '12.50', 'in_stock' => true, 'status' => 'draft', 'description' => "Tab\there\x01"]);

        $response = requestExport(['format' => 'xlsx']);

        expect($response->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->and($response->headers->get('Content-Disposition'))->toMatch('/export-products-[\d-]+\.xlsx/');

        $workbook = exportedWorkbook($response);
        [$header, $row] = $workbook['rows'];

        expect($workbook['name'])->toBe('Products')
            ->and($header['A'])->toBe(['value' => 'Name', 'type' => 'inlineStr', 'style' => '1'])
            ->and($header['G']['value'])->toBe('Notes')
            ->and($row['A'])->toBe(['value' => '=1+1', 'type' => 'inlineStr', 'style' => ''])
            ->and($row['B'])->toBe(['value' => '12.5', 'type' => '', 'style' => ''])
            ->and($row['C']['value'])->toBe('Yes')
            ->and($row['D']['value'])->toBe('Draft')
            ->and($row['G']['value'])->toBe("Tab\there")
            ->and($row)->not->toHaveKeys(['E', 'F']);
    });

    it('removes the temporary file when the export fails', function () {
        ExportProductResource::$usesDefaultExport = false;
        ExportProductResource::$export = Export::make()->columns(['name', new class('Broken', 'description') extends Text
        {
            public function exportValue(Model $record): string
            {
                throw new RuntimeException('Broken column');
            }
        }]);
        exportedProduct('Lamp');
        $before = glob(sys_get_temp_dir().'/admin-export-*') ?: [];

        $this->withoutExceptionHandling();

        expect(fn () => get(route('admin.api.export', ['export-products', 'format' => 'csv', 'scope' => 'all'])))
            ->toThrow(RuntimeException::class, 'Broken column')
            ->and(glob(sys_get_temp_dir().'/admin-export-*') ?: [])->toBe($before);
    });
});
