@include('ra.customer-tools._style')
@php $R = \App\Services\RaCustomerRecords::class; $G = \App\Services\Customers\RaCustomerGroups::class; $boss = in_array(auth()->user()->ra_role, ['owner', 'manager'], true); $keep = array_filter(['q' => $q] + $filters); @endphp
<details class="retail-details details" @if($filters || $errors->has('to')) open @endif><summary>Filter @if($filters)<span class="badge">{{ count($filters) }} on</span>@endif</summary>
<form method="GET" action="{{ route('ra.customers') }}" class="ct-f">@if($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
<div class="field"><label for="cf-g">Group</label><select id="cf-g" name="group"><option value="">Any</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected(($filters['group'] ?? '') === (string) $g->id)>{{ $g->name }}</option>@endforeach<option value="none" @selected(($filters['group'] ?? '') === 'none')>No group</option></select></div>
<div class="field"><label for="cf-b">Bought something</label><select id="cf-b" name="bought"><option value="">Any time or never</option>@foreach($G::BOUGHT as $k => $l)<option value="{{ $k }}" @selected((string) ($filters['bought'] ?? '') === (string) $k)>{{ $l }}</option>@endforeach</select></div>
<div class="field"><label for="cf-c">Contact details</label><select id="cf-c" name="contact"><option value="">Any</option>@foreach($G::CONTACT as $k => $l)<option value="{{ $k }}" @selected(($filters['contact'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
@if($R::sourcesAvailable())<div class="field"><label for="cf-s">Found us through</label><select id="cf-s" name="source"><option value="">Any</option>@foreach($R::STAFF_SOURCES + $R::VERIFIED_SOURCES as $k => $l)<option value="{{ $k }}" @selected(($filters['source'] ?? '') === $k)>{{ $l }}</option>@endforeach<option value="unknown" @selected(($filters['source'] ?? '') === 'unknown')>Not known</option></select></div>@endif
<div class="field"><label for="cf-f">Added from</label><input id="cf-f" type="date" name="added_from" value="{{ $filters['added_from'] ?? '' }}"></div>
<div class="field"><label for="cf-t">Added to</label><input id="cf-t" type="date" name="added_to" value="{{ $filters['added_to'] ?? '' }}"></div>
<div class="actions" style="margin:0"><button class="btn">Show</button>@if($filters)<a class="btn light" href="{{ route('ra.customers', $q !== '' ? ['q' => $q] : []) }}">Clear</a>@endif</div></form>
@if($errors->has('to'))<p class="alert error" role="alert">{{ $errors->first('to') }}</p>@endif
@if($boss && $customers->total())
<div class="ct-f" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--stroke)">
@if($groups->isNotEmpty())<form method="POST" action="{{ route('ra.customer-groups.assign') }}" class="ct-f" style="flex:1 1 min(320px,100%);min-width:0" onsubmit="return confirm('Change the group of '+this.dataset.n+'?')" data-n="{{ $customers->total() === 1 ? 'this customer' : 'all '.number_format($customers->total()).' customers in this list' }}">@csrf
@foreach($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="hidden" name="expect" value="{{ $customers->total() }}">
<div class="field"><label for="cf-to">Put {{ $customers->total() === 1 ? 'this customer' : 'all '.number_format($customers->total()).' in this list' }} in</label><select id="cf-to" name="to">@foreach($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach<option value="">No group</option></select></div><button class="btn soft">Change group</button></form>@endif
<a class="btn soft" href="{{ route('ra.customer-groups.export', $keep) }}">Download this list</a><a class="btn light" href="{{ route('ra.customer-groups') }}">{{ $groups->isEmpty() ? 'Make a group' : 'Edit groups' }}</a></div>
@endif
</details>
