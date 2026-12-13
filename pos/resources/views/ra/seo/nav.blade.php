<nav class="ra-actions" aria-label="SEO sections" style="margin-bottom:12px">
@foreach([['website','ra.seo.index','Website SEO'],['google','ra.seo.google','Google Business Profile'],['posts','ra.seo.posts','Offers & posts'],['kit','ra.seo.kit','Services & products kit'],['listings','ra.seo.listings','Listings & links']] as [$k,$r,$l])
@if(\Illuminate\Support\Facades\Route::has($r))<a class="btn{{ $active === $k ? ' btn-primary' : '' }}" href="{{ route($r) }}" @if($active === $k) aria-current="page" @endif>{{ $l }}</a>@endif
@endforeach
</nav>
