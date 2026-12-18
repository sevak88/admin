<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Http\Requests\ExportRecordsRequest;
use WebtopUs\Admin\Resource;

class ExportController
{
    /**
     * Records are read in chunks of this size, so an export of all records never loads them at once.
     */
    private const int CHUNK_SIZE = 500;

    /**
     * Download the list as a file: the visible page, or every record matching the search and filters.
     *
     * @throws ValidationException When exporting all would pass the row limit.
     * @throws RuntimeException When the file cannot be written.
     */
    public function __invoke(ExportRecordsRequest $request, Resource $adminResource): BinaryFileResponse
    {
        $export = $request->export();
        $format = $request->exportFormat();
        $columns = $export->columnsFor($adminResource);

        $query = $adminResource->query()->with($adminResource->relationshipsOf($columns));
        $request->applyListing($query);

        if ($request->exportsAll()) {
            $count = (clone $query)->count();

            if ($count > $export->rowLimit()) {
                throw ValidationException::withMessages([
                    'scope' => __('admin::ui.export_too_many', ['count' => number_format($count), 'max' => number_format($export->rowLimit())]),
                ]);
            }

            $records = $query->lazy(self::CHUNK_SIZE);
        } else {
            $records = $query->forPage(max(1, $request->integer('page', 1)), $request->integer('per_page', $adminResource->perPage()))->get();
        }

        $path = tempnam(sys_get_temp_dir(), 'admin-export-');

        if ($path === false) {
            throw new RuntimeException('A temporary export file cannot be created.');
        }

        try {
            $writer = $format->writer($path, $adminResource->label());
            $writer->writeRow(array_map(fn (Field $field): string => $field->label, $columns));

            foreach ($records as $record) {
                $writer->writeRow(array_map(fn (Field $field): string|int|float|bool|null => $field->exportValue($record), $columns));
            }

            $writer->close();
        } catch (Throwable $exception) {
            @unlink($path);

            throw $exception;
        }

        return response()
            ->download($path, $export->downloadName($adminResource, $format), ['Content-Type' => $format->contentType()])
            ->deleteFileAfterSend();
    }
}
