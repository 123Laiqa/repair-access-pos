<nav class="ra-return-pages" aria-label="{{ $label }} pages">
 <p class="tiny">{{ $label }}: {{ $paginator->total() }} records
 @if($paginator->total()) · Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} @endif
 · Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</p>
 <div class="actions">
 @if($paginator->currentPage() > 1)<a class="btn soft small" href="{{ $paginator->url(1) }}#{{ $anchor }}">First page</a>@endif
 @if($paginator->previousPageUrl())<a class="btn soft small" href="{{ $paginator->previousPageUrl() }}#{{ $anchor }}">Previous page</a>@endif
 @if($paginator->nextPageUrl())<a class="btn soft small" href="{{ $paginator->nextPageUrl() }}#{{ $anchor }}">Next page</a>@endif
 </div>
</nav>
