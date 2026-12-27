@extends('ra.layout')
@section('title','Repair Agent jobs')
@section('topbar','Repair Agent jobs')
@section('content')
@include('ra.shop-jobs._style')
<div class="sj">
<div><h1>Repair Agent jobs</h1><p>Five jobs your POS does for you. Each one is off until you switch it on.</p></div>
@if(($own = \App\Services\ShopJobs\ShopJobs::ownAddress((int) auth()->user()->ra_shop_id)) !== null)<div class="notice" role="note">You are trying these out. Every message goes to {{ $own ?: 'nobody, because this shop has no email address' }}, never to a customer.</div>@endif
@foreach($jobs as $k => $j)
<section class="card" id="{{ $k }}">
<form method="POST" action="{{ route('ra.shop_jobs.save', $k) }}" id="f-{{ $k }}" style="display:grid;gap:14px">@csrf
<div class="top"><div><h2>{{ $j->name }}</h2><p>{{ $j->about }}</p></div>
@if($j->may)<label class="sw"><input type="checkbox" role="switch" name="enabled" value="1" aria-label="{{ $j->name }}" @checked($j->enabled)><span></span></label>@endif</div>
@if(!$j->may)<p class="off">Your plan does not include this job.</p>
@else
@if($k === 'collect')
<fieldset style="border:0;padding:0;margin:0"><legend style="font-weight:600">Remind after</legend>
@foreach([1 => '1 day', 7 => '7 days', 30 => '30 days'] as $d => $say)<label class="tick"><input type="checkbox" name="days[]" value="{{ $d }}" @checked(in_array($d, $j->settings['days']))> {{ $say }}</label>@endforeach</fieldset>
@if($texts)<label class="f">Send by<select name="channel"><option value="email">Email</option><option value="sms" @selected($j->settings['channel'] === 'sms')>Text message (each one uses SMS credits)</option></select></label>
@else<p class="muted">Sent by email, between 9am and 7pm. Customers with no email address are left out.</p>@endif
@elseif($k === 'stock')
<label class="f">Warn me at this many left<small>For items without their own low stock level. 0 means only items with their own level.</small><input type="number" name="level" min="0" max="1000" inputmode="numeric" value="{{ $j->settings['level'] }}"></label>
@elseif($k === 'summary')
<label class="f">Send it at<small>Leave empty to use your closing time. Today that is {{ $closes ?? 'no summary, because you are closed' }}.</small><input type="time" name="time" value="{{ $j->settings['time'] }}"></label>
@elseif($k === 'late')
<p class="muted">Nothing goes to a customer until someone taps Send.</p>
@if($j->enabled)<p><a class="btn light" href="{{ route('ra.shop_jobs.late') }}">See late repair messages</a></p>@endif
@elseif($k === 'reviews')
<div class="row"><label class="f">Your Google review link<input type="url" name="link" maxlength="255" placeholder="https://g.page/r/..." value="{{ $j->settings['link'] }}"></label>
<label class="f">Hours after collection<input type="number" name="hours" min="0" max="72" value="{{ $j->settings['hours'] }}"></label></div>
@endif
@if(isset($j->text))
<details @if(isset($words[$k])) open @endif><summary>Change the words</summary><div>
<label class="f">Subject<input type="text" name="subject" maxlength="200" value="{{ $j->subject }}"></label>
<label class="f">Message<small>Keep the parts in double brackets. The POS fills them in.@if($k === 'reviews') Your review link and a stop link go underneath.@endif</small><textarea name="text" maxlength="3000">{{ $words[$k] ?? $j->text }}</textarea></label>
</div></details>
@endif
<div class="acts"><button class="btn primary">Save</button>
@if($ai && isset($j->text))<button class="btn light" formaction="{{ route('ra.shop_jobs.words', $k) }}" formnovalidate>Suggest new wording</button>@endif</div>
@endif
</form></section>
@endforeach
<section class="card"><h2>What it did</h2>
@if($done->isEmpty())<p class="muted">Nothing yet.</p>
@else<table><thead><tr><th>When</th><th>Job</th><th>Result</th></tr></thead><tbody>
@foreach($done as $d)<tr><td>{{ \App\Services\RaStaffHours::local((string) $d->updated_at)->format('j M, g:ia') }}</td><td>{{ $jobs[$d->job]->name ?? $d->job }}@if($d->ra_repair_id)<br><small class="muted">RA-R{{ $d->ra_repair_id }}</small>@endif</td>
<td>@if($d->status === 'sent' && $d->body)<a href="{{ route('ra.shop_jobs.show', $d->id) }}">Sent</a>@else{{ ['sent' => 'Sent', 'failed' => 'Not sent: email problem'][$d->status] ?? (['no_email' => 'Left out: no email address', 'repair_moved_on' => 'Not needed any more', 'no_longer_late' => 'Not needed any more', 'not_needed' => 'Marked not needed', 'customer_erased' => 'Customer details erased', 'no_sms_consent' => 'Left out: no text messages'][$d->reason] ?? 'Not sent') }}@endif</td></tr>@endforeach</tbody></table>@endif</section>
</div>
@endsection
