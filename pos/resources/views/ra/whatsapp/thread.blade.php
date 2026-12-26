@extends('ra.layout')
@section('title','WhatsApp')
@section('topbar','WhatsApp')
@section('content')
<div class="pagehead"><div><div class="eyebrow">WhatsApp</div><h1>{{ $name ?? $phone }}</h1>@if($name)<p class="sub">{{ $phone }}</p>@endif</div>
<div class="actions"><a class="btn soft" href="{{ route('ra.whatsapp') }}">All conversations</a></div></div>
@if(session('status'))<div class="notice">{{ session('status') }}</div>@endif
@if(session('error'))<div class="notice error">{{ session('error') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card">
@foreach($messages as $m)
<div style="margin:.4rem 0;{{ $m->direction === 'out' ? 'text-align:right' : '' }}"><div class="tiny">{{ $m->direction === 'out' ? 'You' : ($name ?? 'Customer') }} · {{ \Carbon\Carbon::parse($m->created_at)->format('j M H:i') }}@if($m->status === 'failed') · <strong>not sent</strong>@if($m->error) ({{ $m->error }})@endif @endif</div>
<div style="display:inline-block;max-width:80%;padding:.5rem .7rem;border-radius:10px;background:{{ $m->direction === 'out' ? '#dcf8c6' : '#f1f1f1' }};white-space:pre-wrap;text-align:left">{{ $m->body }}</div></div>
@endforeach
</div>
<div class="card">
@if($canReply)
<form method="POST" action="{{ route('ra.whatsapp.reply', $phone) }}">@csrf<textarea name="body" rows="3" maxlength="4096" required style="width:100%">{{ old('body', is_string(request('words')) ? mb_substr(request('words'), 0, 1000) : '') }}</textarea><button class="btn">Send reply</button></form>
@if(isset($usage['free']))<p class="tiny">{{ $usage['replies'] }} of about {{ number_format($usage['free']) }} free replies used this month.</p>
@elseif($usage)<p class="tiny">{{ $usage['used'] }} of {{ $usage['cap'] }} WhatsApp messages used this month.</p>@endif
@else
<p class="muted">You can reply on WhatsApp within 24 hours of the customer's last message, from your shop's connected number. Otherwise call or text them.</p>
@endif
</div>
@endsection
