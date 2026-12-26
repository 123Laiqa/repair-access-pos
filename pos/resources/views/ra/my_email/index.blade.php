@extends('ra.layout')
@section('title','My emails')
@section('topbar','My emails')
@section('content')
<style>
.me{max-width:820px;display:grid;grid-template-columns:minmax(0,1fr);gap:16px}.me>*{margin:0}.me .btn{min-height:44px}.me h2{margin:0 0 12px}.me ul{list-style:none;margin:0;padding:0;display:grid;gap:10px}.me li a{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:2px 12px;border:1px solid #dbe4ee;border-radius:12px;padding:12px 14px;color:inherit;text-decoration:none}.me li a:hover,.me li a:focus-visible{border-color:#1769d2}.me li b,.me li span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.me li .new::before{content:"";display:inline-block;width:9px;height:9px;border-radius:50%;background:#1769d2;margin-right:8px}.me li .why{grid-column:1/-1;font-weight:700;color:#8a4b00;font-size:14px}.me li .why.bad{color:#b3261e}.me li time,.me li .sub{font-size:14px;color:#51667b}.me .acts{display:flex;gap:10px;flex-wrap:wrap}
</style>
@php
$need = $mails->filter(fn ($m) => $m->matters && !$m->sent_at);
$rest = $mails->reject(fn ($m) => $m->matters && !$m->sent_at);
@endphp
<div class="me">
<div><h1>My emails</h1><p class="sub">Eva can tell you what matters and write your replies. Nothing goes until you press Send.</p></div>
@if($mails->isEmpty())
<section class="card"><h2>Try it with made-up emails</h2><p>See how Eva sorts your inbox and writes a reply. No real mailbox is used.</p>
<form method="POST" action="{{ route('ra.my_email.samples') }}">@csrf<button class="btn">Show me made-up emails</button></form></section>
<section class="card"><h2>Your own Hotmail</h2><p class="sub" style="margin:0">Not open yet. You will be able to connect it here.</p></section>
@else
<p class="notice" style="margin:0">These are made-up emails for trying it out.</p>
@foreach([['Needs you', $need], ['Can wait', $rest]] as [$title, $list])@if($list->isNotEmpty())
<section class="card"><h2>{{ $title }} ({{ $list->count() }})</h2><ul>@foreach($list as $m)<li><a href="{{ route('ra.my_email.show', $m->id) }}">
<b @class(['new' => !$m->read_at])>{{ $m->from_name }}</b><time>{{ \Carbon\Carbon::parse($m->came_at, 'UTC')->tz('Europe/London')->format('D g:i A') }}</time>
<span>{{ $m->subject }}</span><span class="sub">{{ $m->sent_at ? 'Answered' : ($m->reply ? 'Draft ready' : '') }}</span>
@if($m->matters && !$m->sent_at)<span class="why{{ $m->matters === 'Could be a trick' ? ' bad' : '' }}">{{ $m->matters }}</span>@endif</a></li>@endforeach</ul></section>@endif @endforeach
<form method="POST" action="{{ route('ra.my_email.samples') }}" class="acts">@csrf<button class="btn light" name="off" value="0">Start again</button><button class="btn light" name="off" value="1">Remove the made-up emails</button></form>
@endif
</div>
@endsection
