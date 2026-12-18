<nav class="ra-actions" aria-label="SEO sections" style="margin-bottom:12px">
@foreach([['website','ra.seo.index','Website SEO'],['insights','ra.seo.insights','Search & visitors'],['google','ra.seo.google','Google Business Profile'],['posts','ra.seo.posts','Offers & posts'],['photos','ra.seo.photos','Page photos'],['media','ra.seo.media','Customer photos'],['kit','ra.seo.kit','Services & products kit'],['listings','ra.seo.listings','Listings & links'],['report','ra.seo.report','Monthly report']] as [$k,$r,$l])
@if(\Illuminate\Support\Facades\Route::has($r) && ($k !== 'photos' || \App\Services\RaCataloguePhotos::enabled()) && ($k !== 'insights' || \App\Services\Insights\RaGoogleInsights::enabled()))<a class="btn{{ $active === $k ? ' btn-primary' : '' }}" href="{{ route($r) }}" @if($active === $k) aria-current="page" @endif>{{ $l }}</a>@endif
@endforeach
</nav>
