@extends('ra.layout')
@php $title = \App\Services\Phones\MoneyPaper::title($m); $logo = \App\Services\Phones\Papers::dataUri((int) $m->ra_shop_id); $day = \Carbon\Carbon::parse($m->paid_on)->format('d M Y'); @endphp
@section('title', $title.' '.$m->id)
@section('topbar', $title)
@section('content')
<div class="pagehead"><div><h1>{{ $title }} {{ $m->id }}</h1><p class="sub">{{ $m->account }}, {{ $day }}</p></div><div class="actions"><button class="btn" type="button" onclick="raPrintReceipt('80')">Print 80mm</button><a class="btn soft" href="{{ route('ra.accounts.receipt.pdf', $m->id) }}" target="_blank" rel="noopener">A4 PDF</a><button class="btn soft" type="button" onclick="document.getElementById('rt-send').showModal()">Send</button><a class="btn soft" href="{{ route('ra.accounts.show', $m->account_id) }}">Their account</a></div></div>
@include('ra.phones._nav')
@include('ra.operations.partials.retail_document_print')
<div class="card ra-sale-receipt" style="max-width:560px">@if($logo)<img src="{{ $logo }}" alt="{{ $m->shop }}" style="display:block;max-width:min(260px,100%);max-height:90px;margin:0 0 12px">@endif
<h1 class="rt-p">{{ $m->shop }}</h1><p style="white-space:pre-line">{{ trim($m->branch."\n".$m->at."\n".$m->branch_phone) }}</p><h2>{{ $title }} {{ $m->id }}</h2><p>{{ $day }}</p><p><b>{{ $m->direction === 'in' ? 'Received from' : 'Paid to' }}</b> {{ $m->account }}</p>
@foreach($lines as [$k, $v])<p class="mr-l"><span>{{ $k }}</span><b>{{ $v }}</b></p>@endforeach</div>
<style>.mr-l{display:flex;justify-content:space-between;gap:16px;border-top:1px solid var(--stroke);padding:9px 0;margin:0}.mr-l b{text-align:right;overflow-wrap:anywhere}.rt-p{display:none}@media print{.rt-p{display:block}.pagehead,.ph-nav{display:none!important}}#rt-send{border:0;border-radius:16px;padding:22px;width:min(520px,94vw)}#rt-send form+form{margin-top:20px;border-top:1px solid var(--stroke);padding-top:16px}</style>
<dialog id="rt-send" aria-label="Send this receipt"><h2>Send this receipt</h2>
<form method="post" action="{{ route('ra.accounts.receipt.email', $m->id) }}" onsubmit="this.querySelector('button').disabled=true">@csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><div class="field"><label for="rt-e">Email</label><input id="rt-e" type="email" name="to" required maxlength="190" value="{{ old('to', $who['email']) }}"></div>
<div class="field"><label for="rt-w">Message</label><textarea id="rt-w" name="words" rows="4" maxlength="2000" required>{{ old('words', "Hello,\n\nHere is your payment receipt $m->id.\n\nThank you,\n$m->shop") }}</textarea></div><button class="btn">Send the email</button></form>
<form method="post" action="{{ route('ra.accounts.receipt.whatsapp', $m->id) }}" target="_blank">@csrf<div class="field"><label for="rt-n">WhatsApp number</label><input id="rt-n" name="phone" inputmode="tel" required maxlength="30" value="{{ $who['phone'] }}"></div><button class="btn soft">Open WhatsApp</button><p class="tiny">WhatsApp opens with the message and a private link to the receipt. The link works for 60 days. You press send.</p></form>
<p style="margin:16px 0 0"><button class="btn soft" type="button" onclick="this.closest('dialog').close()">Close</button></p></dialog>
@endsection
