@extends('ra.layout')
@section('title','Live chat settings')
@section('topbar','Live Chat')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Live Chat</div><h1>Chat settings</h1>
<p class="sub">Let customers message your team from your retail and trade websites. Staff answer in the Live Chat Inbox and only see the branches they work at.</p></div>
<div class="actions"><a class="btn light" href="{{ route('ra.live_chat.index') }}">Inbox</a></div></div>
<form method="post" action="{{ route('ra.live_chat.settings.save') }}">@csrf
<div class="card"><h2>Website chat</h2>
<input type="hidden" name="enabled" value="0">
<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="enabled" value="1" @checked($s->enabled) style="width:auto;min-height:0"> Show the chat button on my websites</label>
<label for="welcome_message">Message when a team member is online</label>
<input id="welcome_message" name="welcome_message" maxlength="500" value="{{ $s->welcome_message }}" placeholder="Thanks for your message. A member of the team will reply here shortly.">
<label for="offline_message">Message when nobody is online</label>
<input id="offline_message" name="offline_message" maxlength="500" value="{{ $s->offline_message }}" placeholder="We're offline right now. Leave your message and the team will reply here when they're back.">
<p class="tiny">Customers see whether someone is online from staff who have the Live Chat Inbox open.</p></div>

<div class="card"><h2>AI Chat Replies</h2>
<input type="hidden" name="ai_replies_enabled" value="0">
@if($aiAvailable)
<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="ai_replies_enabled" value="1" @checked($s->ai_replies_enabled) style="width:auto;min-height:0"> Let the automated assistant answer first</label>
<p class="tiny">Customers are told they're chatting with an automated assistant and can ask for a person at any time. It hands the conversation to your team when it's unsure, and stops as soon as a member of staff replies. Turning this off hands every automated conversation back to your team straight away.</p>
<fieldset><legend>Websites</legend>
@foreach(['retail'=>'Retail website','trade'=>'Trade website'] as $k=>$l)<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="ai_channels[]" value="{{ $k }}" @checked(in_array($k,$s->ai_channels,true)) style="width:auto;min-height:0"> {{ $l }}</label>@endforeach
</fieldset>
<fieldset><legend>Branches (none ticked means every branch)</legend>
@foreach($branches as $b)<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="ai_branch_ids[]" value="{{ $b->id }}" @checked(is_array($s->ai_branch_ids) && in_array((int)$b->id,$s->ai_branch_ids,true)) style="width:auto;min-height:0"> {{ $b->name }}</label>@endforeach
</fieldset>
@else
<p class="sub">Off. AI Chat Replies aren't available yet, so every conversation goes to your team.</p>
@endif
</div>
<button class="btn" type="submit">Save settings</button>
</form>
@endsection
