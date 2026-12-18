<?php

namespace WebtopUs\Admin\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Exports\Export;
use WebtopUs\Admin\Exports\ExportFormat;

/**
 * Exports the list as the page shows it: the same search, filters and sort,
 * and for the visible rows, the same page and page size.
 */
class ExportRecordsRequest extends IndexRecordsRequest
{
    public const string SCOPE_VISIBLE = 'visible';

    public const string SCOPE_ALL = 'all';

    /**
     * A resource without an export, or an admin its canRun() refuses, gets 404, as for an unknown action.
     *
     * @return array<string, array<int, ValidationRule|string|object>>
     */
    public function rules(): array
    {
        $formats = array_map(fn (ExportFormat $format): string => $format->value, $this->export()->availableFormats());

        return [
            ...parent::rules(),
            'format' => ['required', 'string', Rule::in($formats)],
            'scope' => ['required', 'string', Rule::in([self::SCOPE_VISIBLE, self::SCOPE_ALL])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function export(): Export
    {
        return $this->adminResource()->exportFor($this->user()) ?? abort(404);
    }

    public function exportFormat(): ExportFormat
    {
        return $this->export()->format($this->string('format')->toString()) ?? abort(404);
    }

    public function exportsAll(): bool
    {
        return $this->validated('scope') === self::SCOPE_ALL;
    }
}
