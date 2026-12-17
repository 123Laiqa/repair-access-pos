<p class="actions">
<a class="btn {{ request()->routeIs('ra.marketing') ? 'primary' : 'light' }}" href="{{ route('ra.marketing') }}">Overview</a>
@if(\App\Services\RaMarketing::designOn())<a class="btn {{ request()->routeIs('ra.marketing.designs') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.designs') }}">Banners and videos</a>@endif
@if(\App\Services\RaMarketing::socialOn())<a class="btn {{ request()->routeIs('ra.marketing.posts') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.posts') }}">Posts</a>@endif
@if(\App\Services\RaBusinessListings::available())<a class="btn {{ request()->routeIs('ra.marketing.listings') ? 'primary' : 'light' }}" href="{{ route('ra.marketing.listings') }}">Business listings</a>@endif
</p>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
