{{-- One small pager for every long list (simpler screens). Other shops keep the pager they have. --}}
@if(!\App\Support\RaSimpler::on())
@include('pagination::tailwind')
@elseif($paginator->hasPages())
@php
    $now = $paginator->currentPage(); $last = $paginator->lastPage();
    $show = array_values(array_filter(array_unique([1, $now - 1, $now, $now + 1, $last]), fn ($n) => $n >= 1 && $n <= $last));
    sort($show); $gone = 0;
@endphp
<nav class="ra-pager" aria-label="Pages" data-ra-pager>
@if($paginator->isEmpty())
<p>This page is empty.</p><a href="{{ $paginator->url(1) }}">Go to page 1</a>
@else
<p>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}</p>
<div>
@if($paginator->onFirstPage())<span aria-disabled="true">Previous</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
@foreach($show as $n)
@if($gone && $n > $gone + 1)<span class="gap n" aria-hidden="true">…</span>@endif
@if($n === $now)<span class="n" aria-current="page"><span class="sr-only">Page </span>{{ $n }}</span>@else<a class="n" href="{{ $paginator->url($n) }}" aria-label="Page {{ $n }}">{{ $n }}</a>@endif
@php $gone = $n; @endphp
@endforeach
@if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span aria-disabled="true">Next</span>@endif
</div>
@endif
</nav>
@endif
