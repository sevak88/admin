<h1>{{ $screen }} of {{ $resource->label() }}</h1>
<p>{{ $record?->title ?? 'no record' }}, page {{ request('page', 1) }}</p>
