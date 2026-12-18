<?php

namespace WebtopUs\Admin\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Filters\Filter;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Support\Trash;

class IndexRecordsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->adminResource()->permits('viewAny');
    }

    /**
     * @return array<string, array<int, ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'string', Rule::in($this->adminResource()->sortableAttributes())],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in($this->adminResource()->pageSizes())],
            'trashed' => $this->adminResource()->showsTrashedRecords() ? ['nullable', 'boolean'] : ['prohibited'],
            'tree' => $this->adminResource()->tree() !== null ? ['nullable', 'boolean'] : ['prohibited'],
            ...$this->filterRules(),
        ];
    }

    /**
     * Apply the list's search, filters and sort to a query, as the list page shows it.
     *
     * @param  Builder<Model>  $query
     * @return array<string, array{value: mixed, label: string|null}> The active filters, for the list's chips
     */
    public function applyListing(Builder $query): array
    {
        $adminResource = $this->adminResource();

        // The recycle bin lists only soft deleted records, still inside the resource's query.
        if ($this->boolean('trashed')) {
            Trash::onlyTrashed($query);
        }

        if ($this->filled('search')) {
            $adminResource->applySearch($query, $this->string('search')->toString());
        }

        $activeFilters = $adminResource->applyFilters($query, $this->user(), $this->filterValues(), $this->submittedFilterKeys());

        $adminResource->applySort(
            $query,
            $this->filled('sort') ? $this->string('sort')->toString() : null,
            $this->string('direction', 'asc')->toString(),
        );

        return $activeFilters;
    }

    /**
     * Whether the list asked for the tree and shows the manual order it needs: outside the recycle bin, with no search, sort or active filter.
     *
     * @param  array<string, mixed>  $activeFilters  The filters applyListing() applied, defaults included.
     */
    public function listsTree(array $activeFilters): bool
    {
        return $this->boolean('tree')
            && $this->adminResource()->tree() !== null
            && ! $this->boolean('trashed')
            && ! $this->filled('search')
            && ! $this->filled('sort')
            && $activeFilters === [];
    }

    /**
     * Get the validated filter values, keyed by filter key.
     *
     * @return array<string, mixed>
     */
    public function filterValues(): array
    {
        $filters = $this->validated('filters');

        return is_array($filters) ? $filters : [];
    }

    /**
     * Get the keys of the filters sent, including those sent empty to switch a default off.
     *
     * @return array<int, string>
     */
    public function submittedFilterKeys(): array
    {
        $filters = $this->input('filters');

        return is_array($filters) ? array_map('strval', array_keys($filters)) : [];
    }

    /**
     * Each filter's rules, keyed under `filters.{key}`. Unknown keys are refused, so a request can only name declared filters.
     *
     * @return array<string, array<int, mixed>>
     */
    private function filterRules(): array
    {
        $filters = $this->adminResource()->filtersFor($this->user());

        if ($filters === []) {
            return ['filters' => ['prohibited']];
        }

        $rules = ['filters' => ['nullable', 'array:'.implode(',', array_map(fn (Filter $filter): string => $filter->key, $filters))]];

        foreach ($filters as $filter) {
            foreach ($filter->rules() as $path => $pathRules) {
                $rules[$path === '' ? "filters.{$filter->key}" : "filters.{$filter->key}.{$path}"] = ['nullable', ...$pathRules];
            }
        }

        return $rules;
    }

    public function adminResource(): Resource
    {
        /** @var AdminResource */
        return $this->route('adminResource');
    }
}
