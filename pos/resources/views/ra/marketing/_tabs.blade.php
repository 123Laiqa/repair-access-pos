{{-- Owner, 18 Dec 2026: a Back button on Marketing Studio and its inner pages. --}}
<p style="margin:0 0 8px">@if(request()->routeIs('ra.marketing'))<a class="btn light small" href="{{ \App\Services\RaStarterMenus::active(auth()->user()) ? route('ra.starter.section', ['section' => 'marketing']) : route('ra.pos') }}" data-ra-back>← Back</a>
@else<a class="btn light small" href="{{ route('ra.marketing') }}" data-ra-back>← Back to Marketing Studio</a>@endif</p>
<p class="actions">
<a class="btn {{ request()->routeIs('ra.marketing') ? 'primary' : 'light' }}" href="{{ route('ra.marketing') }}">Overview</a>
@if(auth()->user()->ra_role === 'owner' && \App\Services\Marketing\RaAdsCampaigns::on())<a class="btn {{ request()->routeIs('ra.marketing.campaigns*') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.campaigns') }}">Google Ads campaigns</a>@endif
@if(\App\Services\Marketing\AdsCallsDashboard::enabled() ? \App\Services\Marketing\AdsCallsDashboard::connection(auth()->user()) : \App\Services\RaMarketingPlans::adsSampleOn())<a class="btn {{ request()->routeIs('ra.marketing.ads-sample') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.ads-sample') }}">Google Ads calls</a>@endif
@if(\App\Services\RaMarketingPlans::chatOn())<a class="btn {{ request()->routeIs('ra.marketing.chat') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.chat') }}">Studio chat</a>@endif
@if(\App\Services\RaMarketing::designOn())<a class="btn {{ request()->routeIs('ra.marketing.designs') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.designs') }}">Banners and videos</a>@endif
@if(\App\Services\RaMarketing::socialOn())<a class="btn {{ request()->routeIs('ra.marketing.posts') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.posts') }}">Posts</a>@endif
@if(\App\Services\RaPageHelp::enabled())@php $phWaiting = \App\Services\RaPageHelp::waiting((int) auth()->user()->ra_shop_id); @endphp<a class="btn {{ request()->routeIs('ra.marketing.page_help') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.page_help') }}">Help with your pages{{ $phWaiting ? ' ('.$phWaiting.')' : '' }}</a>@endif
@if(\App\Services\RaBusinessListings::available())<a class="btn {{ request()->routeIs('ra.marketing.listings') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.listings') }}">Business listings</a>@endif
@if(\App\Services\RaMarketingPlans::plansOn())<a class="btn {{ request()->routeIs('ra.marketing.plans') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.plans') }}">Plans</a>@endif
</p>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
