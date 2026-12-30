@php($P = \App\Services\PhoneScreens::class) @php($boss = $P::boss($u)) @php($mine = $task->owner_user_id === $u->id || $task->lead_user_id === $u->id || $boss)
@php($working = $mine && in_array($task->status, ['todo', 'paused', 'blocked', 'in_progress'], true)) @php($checker = $task->status === 'review' && ($boss || ($task->reviewer_user_id === $u->id && $task->owner_user_id !== $u->id)))
@if($working && (request()->has('finish') || $errors->has('evidence') || $errors->has('evidence_url')))
<h1 class="p-h20">{{ $task->title }}</h1><p class="p-sub">{{ $task->client_id ? $task->client->displayName() : 'No customer' }}</p>
<form method="post" action="{{ route('work.act', $task) }}">@csrf<input type="hidden" name="action" value="finish">
<label for="p-note">What did you do?</label><textarea id="p-note" name="evidence_note" class="p-big">{{ old('evidence_note') }}</textarea>
<label for="p-url">Link to show it{{ ($tpl['evidence'] ?? 'note') === 'link' ? '' : ' (if any)' }}</label><input id="p-url" name="evidence_url" inputmode="url" placeholder="https://" value="{{ old('evidence_url') }}">
@if($task->needs_review)<p class="p-tip">@include('phone._icon', ['i' => 'person', 'w' => 20])<span>{{ $task->reviewer ? $P::first($task->reviewer).' checks' : 'Your team lead checks' }} it, then it closes.</span></p>@endif
<button class="p-btn main">Mark as finished</button></form>
@else
@php([$say, $tone] = $P::label($task, $boss))
<p style="margin:0 0 8px"><span class="p-pill {{ $tone }}">{{ $say === 'Just given' ? 'To do' : $say }}</span></p>
<h1 class="p-h22">{{ $task->title }}</h1>
<dl class="p-card p-facts"><div><dt>Customer</dt><dd>{{ $task->client_id ? $task->client->displayName() : 'None' }}</dd></div><div><dt>By</dt><dd>{{ ucfirst($P::when($task->due_at)) }}</dd></div>
@if($boss)<div><dt>For</dt><dd>{{ $task->owner ? $P::first($task->owner) : 'No one yet' }}</dd></div>@endif<div><dt>From</dt><dd>{{ $task->giver ? $P::first($task->giver) : ($task->lead ? $P::first($task->lead) : 'The CRM') }}</dd></div></dl>
@if($task->instructions && rtrim($task->instructions, '.') !== $task->title)<div class="p-card p-pad"><b>What to do</b><p>{!! nl2br(e($task->instructions)) !!}</p></div>@endif
@if($task->blocker)<div class="p-card p-pad p-stuck"><b>{{ $task->status === 'blocked' ? 'Stuck' : 'Note' }}</b><p>{{ $task->blocker }}</p></div>@endif
@if($task->evidence_note || $task->evidence_url)<div class="p-card p-pad"><b>What was done</b><p>{{ $task->evidence_note }}@if($task->evidence_url) <a href="{{ $task->evidence_url }}" rel="noopener" target="_blank">{{ $task->evidence_url }}</a>@endif</p></div>@endif
@php($open = $P::mayOpenClient($u, $task)) @php($ads = $u->can_('admin.google_ads'))
@if($open || $ads)<div class="p-pair">@if($open)<a class="p-btn" href="{{ route('clients.show', $task->client_id) }}">Open customer</a>@endif @if($ads)<a class="p-btn" href="{{ route('admin.google_ads') }}">Google Ads</a>@endif</div>@endif
@if($working)
<div class="p-pair"><form method="post" action="{{ route('work.act', $task) }}">@csrf<button class="p-btn" name="action" value="{{ $task->status === 'in_progress' ? 'pause' : 'start' }}">{{ $task->status === 'in_progress' ? 'Pause' : 'Start' }}</button></form>
<button type="button" class="p-btn bad" onclick="const f=document.getElementById('p-stuck');f.hidden=!f.hidden;f.hidden||f.elements.blocker.focus()">I’m stuck</button></div>
<form method="post" action="{{ route('work.act', $task) }}" id="p-stuck" hidden>@csrf<input type="hidden" name="action" value="block"><label for="p-why">What is stopping you?</label><input id="p-why" name="blocker" maxlength="500" required><button class="p-btn bad">Tell {{ $task->lead && $task->lead_user_id !== $u->id ? $P::first($task->lead) : 'the team' }}</button></form>
<a class="p-btn main" href="{{ route('work.show', [$task, 'finish' => 1]) }}">Finish</a>
@elseif($checker)
<form method="post" action="{{ route('work.act', $task) }}">@csrf<label for="p-back">What needs changing? (to send back)</label><input id="p-back" name="note" maxlength="480">
<div class="p-pair"><button class="p-btn" name="action" value="return">Send back</button><button class="p-btn main" name="action" value="approve">Approve</button></div></form>
@endif
@endif
