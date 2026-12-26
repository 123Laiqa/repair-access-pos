@extends('ra.layout')
@section('title', 'Research')
@section('topbar', 'Research')
@section('content')
<div class="pagehead"><div><div class="eyebrow">{{ $shopScope ? 'Integrations' : 'Super Admin' }}</div><h1>Research</h1>
<p class="sub">Market and content research with the platforms' own official tools. Nothing is scraped. {{ $shopScope ? 'Your shop uses its own Meta and TikTok apps and its own connected Facebook account.' : 'Meta searches run on your own Facebook account.' }} Results are shown, not stored.</p></div>@if(!$shopScope && config('ra_social_screens.watch_admin'))<div class="actions"><a class="btn" href="{{ route('ra.admin.watch') }}">Shops to watch</a></div>@endif</div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="card"><h2>{{ $shopScope ? 'Your shop\'s account' : 'Your accounts' }}</h2>
<p><b>Facebook and Instagram:</b>
@if($meta) connected as {{ $meta->account_name }}{{ $meta->ig_business_id ? ' (Instagram business account found)' : ' (no Instagram business account on your Pages)' }}.
@if($canManage)<form method="POST" action="{{ route($rn . '.disconnect', 'meta') }}" style="display:inline">@csrf<button class="btn light small" type="submit">Disconnect</button></form>@endif
@elseif($apps['meta'] && $canManage)<a class="btn" href="{{ route($rn . '.meta.connect') }}">Connect my Facebook account</a>
@elseif($apps['meta']) not connected yet. Ask the shop owner to connect it. @else not available until the Meta app is added{{ $canManage ? ' below' : ' by the shop owner' }}. @endif</p>
<p class="tiny">The Meta Ad Library needs your Facebook account to have completed Meta's identity confirmation. Instagram tools need an Instagram business or creator account linked to one of your Facebook Pages.</p>
</div>

<div class="card"><h2>Search</h2>
<form method="GET" action="{{ route($rn) }}" class="form-grid">
<label>Tool<select name="tool">
<option value="meta_ads" @selected($tool === 'meta_ads')>Meta Ad Library: competitors' current ads</option>
<option value="ig_hashtag" @selected($tool === 'ig_hashtag')>Instagram: top posts for a hashtag</option>
<option value="ig_account" @selected($tool === 'ig_account')>Instagram: a public business account</option>
<option value="tiktok_ads" @selected($tool === 'tiktok_ads')>TikTok ad library (last 30 days)</option></select></label>
<label>Words, hashtag or username<input name="q" value="{{ $q }}" maxlength="100" required></label>
<label>Country<input name="country" value="{{ $country }}" maxlength="2" style="width:60px"></label>
<div><button class="btn" type="submit">Search</button></div></form>
<p class="tiny">Also: <a href="{{ config('ra_research.creative_center') }}" target="_blank" rel="noopener">TikTok Creative Center</a> (top ads and trends) ·
<a href="{{ config('ra_research.meta_ad_library_site') }}" target="_blank" rel="noopener">Meta Ad Library website</a>
@if(\Illuminate\Support\Facades\Route::has('ra.reference-prices')) · <a href="{{ route('ra.reference-prices') }}">Price research (reference prices)</a>@endif</p>
</div>

@if($rows !== null)
<div class="card"><h2>{{ count($rows) }} result{{ count($rows) === 1 ? '' : 's' }}</h2><div class="table-wrap"><table><thead><tr><th>Who</th><th>Details</th><th>Text</th><th>Since</th><th>Where</th><th></th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row['who'] }}</td><td>{{ $row['title'] }}</td><td>{{ $row['text'] }}</td><td>{{ $row['since'] }}</td><td>{{ $row['where'] }}</td>
<td>@if($row['link'] && preg_match('#^https://#', $row['link']))<a href="{{ $row['link'] }}" target="_blank" rel="noopener noreferrer">Open</a>@endif</td></tr>
@empty<tr><td colspan="6">Nothing found.</td></tr>@endforelse
</tbody></table></div></div>
@endif

@if($canManage)
<div class="card"><h2>{{ $shopScope ? 'Your apps' : 'Platform apps' }}</h2>
<p class="tiny">The app keys come from {{ $shopScope ? 'your own' : 'the' }} Meta for Developers and TikTok for Developers accounts. In the Meta app, add this as a valid OAuth redirect URI: <code>{{ $callback }}</code>. They are stored encrypted and never shown again. TikTok's ad library also needs TikTok to approve research access for the app.</p>
@foreach(\App\Services\RaResearch::PROVIDERS as $p => $label)
<form method="POST" action="{{ route($rn . '.app', $p) }}" class="form-grid">@csrf
<b>{{ $label }}</b>{{ $apps[$p] ? ' · saved' : ' · not set' }}
<label>{{ $p === 'meta' ? 'App ID' : 'Client key' }}<input name="client_id" value="{{ $apps[$p]->client_id ?? '' }}" required></label>
<label>{{ $p === 'meta' ? 'App secret' : 'Client secret' }}<input name="client_secret" type="password" autocomplete="off" placeholder="{{ $apps[$p] ? 'Leave blank to keep' : '' }}"></label>
<div><button class="btn light" type="submit">Save</button></div></form>
@endforeach
</div>
@endif

<div class="card"><h2>Your recent searches</h2><ul>@forelse($recent as $l)<li>{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('j M H:i') }} · {{ $l->tool }} · {{ $l->query }} · {{ $l->results }} results</li>@empty<li>None yet.</li>@endforelse</ul></div>
@endsection
