@extends('ra.layout')
@section('title', $m['subject'] ?: 'Email')
@section('topbar','Business Email')
@section('content')
<div class="pagehead"><div><div class="eyebrow">{{ $mb->email }} · {{ $folder==='sent'?'Sent':'Inbox' }}</div><h1>{{ $m['subject'] !== '' ? $m['subject'] : '(no subject)' }}</h1></div>
@if($canSend)<div class="actions">
<a class="btn" href="{{ route('ra.email.compose',[$mb->id,'mode'=>'reply','folder'=>$folder,'uid'=>$m['uid']]) }}">Reply</a>
<a class="btn soft" href="{{ route('ra.email.compose',[$mb->id,'mode'=>'replyall','folder'=>$folder,'uid'=>$m['uid']]) }}">Reply all</a>
<a class="btn light" href="{{ route('ra.email.compose',[$mb->id,'mode'=>'forward','folder'=>$folder,'uid'=>$m['uid']]) }}">Forward</a></div>@endif</div>
@include('ra.business_email._tabs')
<div class="card">
<p><b>From:</b> {{ $m['from_name'] ? $m['from_name'].' <'.$m['from'].'>' : $m['from'] }}<br>
<b>To:</b> {{ collect($m['to'])->pluck('email')->implode(', ') }}@if($m['cc'])<br><b>Cc:</b> {{ collect($m['cc'])->pluck('email')->implode(', ') }}@endif<br>
@if($m['date'])<b>Date:</b> {{ \Illuminate\Support\Carbon::parse($m['date'])->timezone(config('app.timezone'))->format('j M Y H:i') }}@endif</p>
<hr class="separator">
@if($folder==='sent' && trim((string) $m['html'])!=='' && \App\Services\RaEmailCompose::enabled())
{{-- The shop's own sent email, as the customer sees it: no scripts, forms or outside images can run in this frame. --}}
<iframe sandbox title="The email as sent" style="width:100%;height:680px;border:1px solid #dbe5f0;border-radius:10px;background:#fff" srcdoc="{{ '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src '.e(\App\Services\RaEmailCompose::imageHost()).' data:; style-src \'unsafe-inline\'">'.$m['html'] }}"></iframe>
@else<div style="white-space:pre-wrap;overflow-wrap:anywhere;font-family:inherit">{{ $m['body'] }}</div>@endif
@if($m['html'] && trim($m['text'])==='')<p class="tiny">Shown as plain text. Formatting, images and links from outside senders are not loaded in the POS.</p>@endif
@if($m['attachments'])<hr class="separator"><h3>Attachments</h3><ul>@foreach($m['attachments'] as $a)
<li><a href="{{ route('ra.email.attachment',[$mb->id,$folder,$m['uid'],$a['id']]) }}" rel="noopener">{{ $a['name'] }}</a> <span class="tiny">{{ number_format(max(1,$a['size'])/1024, 0) }} KB · download only</span></li>@endforeach</ul>@endif
</div>
@endsection
