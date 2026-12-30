@if(\App\Services\SupportWho::on())
@php
    $t = request()->route('ticket'); $t = $t instanceof \App\Models\Ticket ? $t : \App\Models\Ticket::find($t);
    $about = $t?->client_id ? \App\Models\Client::query()->visibleTo(auth()->user())->find($t->client_id) : null;
    $people = $about ? $about->contacts : collect(); $access = $about ? \App\Services\SupportWho::forClient($about, $people) : [];
@endphp
<details class="card" open><summary><b>Who is contacting us?</b></summary>
@if($people->isNotEmpty())<ul class="small" style="margin:10px 0;padding-left:18px">@foreach($people as $c)<li><b>{{ $c->name }}</b>, {{ strtolower(\App\Services\SupportWho::LABEL[$access[$c->id]['level']]) }}: {{ \App\Services\SupportWho::short($access[$c->id]['level']) }}</li>@endforeach</ul>@endif
<p class="small muted">Anyone else: nothing about the account.</p>
@include('support._form')</details>
@endif
