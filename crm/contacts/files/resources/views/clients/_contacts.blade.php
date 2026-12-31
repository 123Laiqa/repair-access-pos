@php
    $people = $client->contacts->sortBy([fn ($a, $b) => ($a->payment_order ?? 9) <=> ($b->payment_order ?? 9), fn ($a, $b) => $a->id <=> $b->id])->values();
    $own = fn ($c) => implode(' · ', array_filter([$c->phone, $c->email])); $shop = implode(' · ', array_filter([$client->phone, $client->email]));
    $reach = fn ($c) => $own($c) ?: ($shop ? 'through the shop: '.$shop : 'no phone or email yet');
    $ask = $people->where('suppressed', false);
    $pay = $ask->whereNotNull('payment_order'); $small = $ask->where('gets_small_details', true); $tips = $ask->where('marketing_consent', true);
    $seen = \App\Models\Client::query()->visibleTo($u)->select('id');
    $elsewhere = \App\Models\Contact::with('client')->whereIn('person_key', $people->pluck('person_key')->filter())->where('client_id', '!=', $client->id)->whereIn('client_id', $seen)->get()->groupBy('person_key');
    $several = \App\Services\OtherEmails::on(); $access = \App\Services\SupportWho::forClient($client, $people);
    $signs = \App\Services\PosLogins::on() ? \App\Models\PosLogin::with('shop')->whereIn('contact_id', $people->pluck('id'))->get()->groupBy('contact_id') : collect();
@endphp
<div class="card"><h2>Who to contact</h2><dl>
  <dt>Payments</dt><dd>@forelse($pay as $c)<b>{{ $c->payment_order }}. {{ $c->name }}</b> <span class="small muted">{{ $reach($c) }}</span><br>@empty<span class="muted">Not chosen yet. Choose an owner, director or manager.</span>@endforelse</dd>
  <dt>Small details</dt><dd>@forelse($small as $c)<b>{{ $c->name }}</b> <span class="small muted">{{ $reach($c) }}</span><br>@empty<span class="muted">Not chosen yet</span>@endforelse</dd>
  <dt>Marketing tips</dt><dd>@forelse($tips as $c)<b>{{ $c->name }}</b> <span class="small muted">{{ $reach($c) }}</span><br>@empty<span class="muted">Not chosen yet</span>@endforelse</dd>
</dl><p class="small muted" style="margin-bottom:0">For a payment, try 1 first, then 2, then 3. Never ask shop staff about payments.</p></div>
<div class="card" style="grid-column:1/-1;margin-top:0"><h2>Contacts</h2>
@if($errors->any())<p class="small" style="color:#b42318">{{ $errors->first() }}</p>@endif
@if($several)<div style="margin:0 0 16px"><b>The business</b><div class="small">{{ $client->email ?: 'No email yet' }}@if($client->email) <span class="badge">main</span>@endif</div>
@include('clients._other_emails', ['who' => $client, 'k' => 'biz'])</div>@endif
<div class="grid g3" style="gap:12px 24px">@forelse($people as $c)
<div><b>{{ $c->name }}</b> <span class="badge">{{ $c->roleName() }}</span> @if($c->suppressed)<span class="badge b-urgent">do not contact</span>@endif
<div class="small">{{ $c->email }} @if($several && $c->email)<span class="badge">main</span> @endif{{ $c->phone }} @if($c->preferred_channel)· prefers {{ $c->preferred_channel }}@endif @if($c->job_title)· {{ $c->job_title }}@endif</div>
@if($several)@include('clients._other_emails', ['who' => $c, 'k' => 'p'.$c->id])@endif
@foreach($signs->get($c->id, []) as $l)<div class="small muted">POS login: @if($l->works()){{ strtolower(\App\Models\PosLogin::LEVELS[$l->level]) }}, {{ $l->where_() }}@else{{ $l->removed_at ? 'removed '.$l->removed_at->format('j M Y') : 'switched off' }}@endif, {{ $l->email }}</div>@endforeach
@isset($access[$c->id])<div class="small">Support may discuss: <b>{{ \App\Services\SupportWho::short($access[$c->id]['level']) }}</b></div>@endisset
@if($also = $elsewhere->get($c->person_key))<div class="small muted">Also at @foreach($also as $a)<a href="{{ route('clients.show', $a->client_id) }}">{{ $a->client->displayName() }}</a> ({{ strtolower($a->roleName()) }}){{ $loop->last ? '' : ', ' }}@endforeach</div>@endif
@if($u->can_('clients.edit'))<details><summary class="small">Change</summary>
<form method="post" action="{{ route('clients.people.update', [$client, $c]) }}" style="margin-top:8px">@csrf @method('put') @include('clients._contact_fields', ['c' => $c, 'k' => 'c'.$c->id])
@if($also)<p class="small muted">A new name, email or phone is saved at their other shops too.</p>@endif
<button class="btn sm">Save</button></form>
<form method="post" action="{{ route('clients.people.remove', [$client, $c]) }}" style="margin-top:8px" onsubmit="return confirm('Remove this contact from this client?')">@csrf @method('delete')<button class="btn ghost sm">Remove from this client</button></form></details>@endif</div>
@empty<p class="muted">No contacts yet.</p>@endforelse</div>
@if($u->can_('clients.edit'))
<details><summary class="small">Add contact</summary>
<form method="post" action="{{ route('clients.people', $client) }}" style="margin-top:8px">@csrf @include('clients._contact_fields', ['c' => new \App\Models\Contact(), 'k' => 'new'])<button class="btn sm">Save contact</button></form></details>
@php $others = \App\Models\Contact::with('client')->whereIn('client_id', $seen)->where('client_id', '!=', $client->id)->whereNotNull('person_key')->whereNotIn('person_key', $people->pluck('person_key')->filter())->orderBy('name')->get()->unique('person_key'); @endphp
@if($others->isNotEmpty())<details><summary class="small">Add someone from another shop</summary>
<form method="post" action="{{ route('clients.people', $client) }}" style="margin-top:8px">@csrf
<div class="field"><label for="same_as">Person</label><select id="same_as" name="same_as" required><option value="">Choose</option>@foreach($others as $o)<option value="{{ $o->id }}">{{ $o->name }}, {{ $o->client->displayName() }}</option>@endforeach</select></div>
@include('clients._contact_fields', ['c' => new \App\Models\Contact(), 'k' => 'same', 'same' => true])<button class="btn sm">Add to this client</button></form></details>@endif
@endif
</div>
