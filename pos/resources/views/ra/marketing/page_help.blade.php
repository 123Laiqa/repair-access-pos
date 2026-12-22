@extends('ra.layout')
@section('title','Help with your pages')
@section('topbar','Marketing Studio')
@section('content')
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Help with your pages</h1>
<p class="muted">Our team can post and tidy up your pages for you. We ask first, and you say Yes. We never need your password.</p></div></div>
@include('ra.marketing._tabs')
@if(!$isOwner)<div class="alert">Only the shop owner can answer or change these. You can see what has been done.</div>@endif

@foreach($waiting as $q)
<div class="card"><h2>{{ $q->place_name }}: {{ lcfirst($q->job_name) }}?</h2>
<p style="white-space:pre-wrap;border-left:3px solid var(--ra-line,#cfdfed);padding-left:12px;overflow-wrap:anywhere">{{ $q->words }}</p>
@if($q->ra_design_job_id)<p><a href="{{ route('ra.marketing.design.file', $q->ra_design_job_id) }}" target="_blank" rel="noopener">See the picture or video</a></p>@endif
@if($q->branch_name)<p class="muted">Branch: {{ $q->branch_name }}</p>@endif
@if($isOwner)<form method="POST" action="{{ route('ra.marketing.page_help.answer', $q->id) }}" class="actions">@csrf
<button class="btn primary" style="min-height:44px" name="answer" value="yes" type="submit">Yes</button>
@if($q->routine)<button class="btn light" style="min-height:44px" name="answer" value="always" type="submit">Always allow</button>@endif
<button class="btn light" style="min-height:44px" name="answer" value="no" type="submit">No</button></form>
@if($q->routine)<p class="muted">Always allow covers posts, replies and photos on {{ $q->place_name }}. Changing your page details always needs its own Yes.</p>@endif
@endif
<p class="muted">Asked {{ \Carbon\Carbon::parse($q->created_at)->timezone('Europe/London')->format('j M, H:i') }}. Runs out {{ \Carbon\Carbon::parse($q->expires_at)->timezone('Europe/London')->format('j M') }}.</p></div>
@endforeach
@if($waiting->isEmpty())<div class="card"><h2>Nothing to answer</h2><p class="muted">When we'd like to do something on your pages, it shows here and in your phone app.</p></div>@endif

<div class="card"><h2>Your pages</h2>
<div class="table-wrap"><table class="table"><tbody>
@foreach(\App\Services\RaPageHelp::PLACES as $k => $label)
@php $on = isset($always[$k]); $page = $pages[$k] ?? null; @endphp
<tr><td><strong>{{ $label }}</strong><br><span class="muted">{{ $page ? $page['name'] : 'Not connected' }}</span></td>
<td>{{ !$page ? '' : ($on ? 'Routine work is always allowed' : 'We ask every time') }}</td>
<td>@if($isOwner && $page)<form method="POST" action="{{ route('ra.marketing.page_help.always') }}">@csrf<input type="hidden" name="place" value="{{ $k }}"><input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
<button class="btn light" style="min-height:44px" type="submit" aria-label="{{ $on ? 'Ask me every time for' : 'Always allow routine work on' }} {{ $label }}">{{ $on ? 'Ask me every time' : 'Always allow' }}</button></form>
@elseif($isOwner)<a class="btn light" href="{{ route('ra.marketing') }}">Connect</a>@endif</td></tr>
@endforeach</tbody></table></div>
@if(config('ra_page_help.meta_business_id') || config('ra_page_help.google_manager_email'))
<details><summary>For jobs we do by hand</summary><p>Replies, photos and page details need a role on the page itself. You can remove it at any time.</p><ul>
@if(config('ra_page_help.meta_business_id'))<li>Facebook and Instagram: in Meta Business Settings, add us as a partner with ID <strong>{{ config('ra_page_help.meta_business_id') }}</strong>.</li>@endif
@if(config('ra_page_help.google_manager_email'))<li>Google: in your Business Profile, add <strong>{{ config('ra_page_help.google_manager_email') }}</strong> as a manager.</li>@endif
</ul></details>@endif</div>

<div class="card"><h2>What we've done</h2>
<div class="table-wrap"><table class="table"><thead><tr><th>When</th><th>Page</th><th>What</th><th>Result</th><th></th></tr></thead><tbody>
@forelse($rows as $q)<tr><td>{{ \Carbon\Carbon::parse($q->created_at)->timezone('Europe/London')->format('j M, H:i') }}</td><td>{{ $q->place_name }}</td>
<td>{{ $q->job_name }}<br><span class="muted">{{ \Illuminate\Support\Str::limit($q->words, 140) }}</span></td>
<td>{{ $q->state_name }}@if($q->decided_via === 'always') <span class="muted">(always allowed)</span>@endif @if($q->done_note)<br><span class="muted">{{ $q->done_note }}</span>@endif @if($q->error)<br><span class="muted">{{ $q->error }}</span>@endif</td>
<td>@if($isOwner && in_array($q->state, ['approved', 'posting'], true))<form method="POST" action="{{ route('ra.marketing.page_help.stop', $q->id) }}">@csrf<button class="btn light small" type="submit">Stop this</button></form>@endif</td></tr>
@empty<tr><td colspan="5">Nothing yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
