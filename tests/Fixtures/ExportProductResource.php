<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Exports\Export;
use WebtopUs\Admin\Fields\Text;

/**
 * Products with filters and an export. Set $export to change it, or to null to turn it off.
 */
class ExportProductResource extends FilteredProductResource
{
    public static ?Export $export = null;

    public static bool $usesDefaultExport = true;

    public static function uriKey(): string
    {
        return 'export-products';
    }

    public function label(): string
    {
        return 'Products';
    }

    /**
     * The name can be searched and sorted, so exports can be checked against the list order.
     */
    public function fields(): array
    {
        $fields = parent::fields();
        $fields[0]->sortable()->searchable();

        return $fields;
    }

    public function export(): ?Export
    {
        if (! self::$usesDefaultExport) {
            return self::$export;
        }

        return Export::make()->columns([
            'name',
            'price',
            'in_stock',
            'status',
            'released_on',
            'category',
            Text::make('Notes', 'description'),
        ]);
    }

    public static function reset(): void
    {
        self::$export = null;
        self::$usesDefaultExport = true;
    }
}
