@php $t = $result['ticket']; @endphp
<div class="spt-head"><div><h1>{{ $t ? ($t['number'] ?: 'Support ticket') : 'Support ticket' }}</h1>@if($t)<p>{{ $t['subject'] }} · {{ $t['customer'] }}</p>@endif</div>
<a class="spt-back" href="{{ route('ra.spt.page', 'support-tickets') }}">← Back to Support Tickets</a></div>
@if($result['error'])<div class="spt-note err" role="alert">{{ $result['error'] }}</div>
@elseif(!$t)@if($configured)<div class="spt-note">That ticket was not found.</div>@endif
@else
<div class="spt-box" style="margin-bottom:14px">
<p><span class="spt-badge o">{{ \App\Services\Spt\RaSptDashboard::TICKET_STATUSES[$t['status']] ?? ucfirst($t['status']) }}</span></p>
@if($t['first'])<div style="padding:10px 12px;border-radius:12px;background:#f9fafb;margin-bottom:8px"><strong class="tiny">Customer</strong><div style="white-space:pre-wrap">{{ $t['first'] }}</div></div>@endif
@foreach($t['messages'] as $m)
<div style="padding:10px 12px;border-radius:12px;margin-bottom:8px;{{ $m['from'] === 'SPT' ? 'background:#fff7ed;margin-left:40px' : 'background:#f9fafb;margin-right:40px' }}"><strong class="tiny">{{ $m['from'] }} · {{ $m['at'] }}</strong><div style="white-space:pre-wrap">{{ $m['body'] }}</div></div>
@endforeach
</div>
@if($writes)
<div class="spt-box">
<form method="POST" action="{{ route('ra.spt.do', ['ticket-reply', $t['id']]) }}" style="margin-bottom:12px">@csrf
<label for="spt-reply"><strong>Reply as SPT</strong></label>
<textarea id="spt-reply" name="body" required maxlength="4000" rows="4" style="width:100%;border:1px solid #e5e7eb;border-radius:9px;padding:8px;margin:6px 0"></textarea>
<button class="spt-btn">Send reply</button></form>
<form method="POST" action="{{ route('ra.spt.do', ['ticket-status', $t['id']]) }}" class="spt-act">@csrf
<select name="status" aria-label="Ticket status">@foreach(\App\Services\Spt\RaSptDashboard::TICKET_STATUSES as $v => $l)<option value="{{ $v }}" @selected($t['status'] === $v)>{{ $l }}</option>@endforeach</select>
<button class="spt-btn soft">Update status</button></form>
</div>
@else<p class="tiny">Replying from the POS is switched off. Reply in SPT admin.</p>@endif
@endif
