{{-- A tag's page: the products that carry it. TagResource names it in views() for the show screen. --}}
@php
    $products = $record->products()->with('category')->orderByDesc('units_sold')->get();
@endphp

<header class="tag-page__header">
    <div>
        <h1>{{ $record->name }}</h1>
        <p>{{ $products->count() }} {{ Str::plural('product', $products->count()) }}, {{ number_format($products->sum('units_sold')) }} sold</p>
    </div>
    @if ($resource->allows(\WebtopUs\Admin\RecordAction::Update, $record))
        <a class="tag-page__edit" href="{{ route('admin.app', 'resources/tags/records/'.$record->getKey().'/edit') }}">Edit tag</a>
    @endif
</header>

<div class="tag-page__table">
    <table>
        <thead><tr><th scope="col">Product</th><th scope="col">Category</th><th scope="col">Price</th><th scope="col">Sold</th></tr></thead>
        <tbody>
            @forelse ($products as $product)
                <tr>
                    <td><a href="{{ route('admin.app', 'resources/products/records/'.$product->getKey()) }}">{{ $product->name }}</a></td>
                    <td>{{ $product->category?->name }}</td>
                    <td>€{{ $product->price }}</td>
                    <td>{{ number_format($product->units_sold) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No product has this tag yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<style>
    .tag-page__header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
    .tag-page__header h1 { font-size: 1.5rem; font-weight: 600; }
    .tag-page__header p { color: var(--admin-muted); font-size: 0.875rem; }
    .tag-page__edit { padding: 0.5rem 0.875rem; border-radius: 0.375rem; background: var(--admin-accent); color: var(--admin-accent-ink); font-size: 0.875rem; font-weight: 500; }
    .tag-page__table { margin-top: 1.25rem; overflow-x: auto; border-radius: 0.5rem; background: var(--admin-surface); box-shadow: var(--admin-card-shadow); }
    .tag-page__table table { width: 100%; font-size: 0.875rem; text-align: left; }
    .tag-page__table th { color: var(--admin-muted); font-weight: 500; }
    .tag-page__table th, .tag-page__table td { padding: 0.75rem 1.25rem; border-bottom: 1px solid var(--admin-line-soft); }
    .tag-page__table td a { color: var(--admin-accent); font-weight: 500; }
</style>
