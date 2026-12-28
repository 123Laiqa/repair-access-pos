@extends('ra.layout')
@section('title', 'Invoice wording')
@section('topbar', 'Invoice wording')
@section('content')
<div class="pagehead"><div><h1>Invoice wording</h1><p class="sub">What customers see at the bottom of an invoice or receipt.</p></div></div>
@include('ra.phones._nav')
@php $o = auth()->user()->ra_role === 'owner'; @endphp
<form class="card" method="post" action="{{ route('ra.accounts.wording.save') }}">@csrf
@foreach([['bank_details', 'Bank details', 600, 4, 'Bank name, account name, sort code and account number'], ['payment_note', 'Payment note', 600, 2, 'For example: please use the invoice number as the reference'], ['invoice_terms', 'Invoice terms', 4000, 5, ''], ['receipt_terms', 'Till receipt terms', 1500, 4, '']] as [$k, $t, $max, $rows, $hint])
<div class="field"><label for="w-{{ $k }}">{{ $t }}</label><textarea id="w-{{ $k }}" name="{{ $k }}" maxlength="{{ $max }}" rows="{{ $rows }}" placeholder="{{ $hint }}" @readonly(!$o)>{{ old($k, $s->$k) }}</textarea></div>
@endforeach
<label class="ph-check"><input type="checkbox" name="show_balance" value="1" @checked($s->show_balance) @disabled(!$o)> Show the previous and new balance on bulk sale invoices</label>
@if($o)<button class="btn" style="margin-top:16px">Save</button>@else<p class="tiny">Only the owner can change this.</p>@endif</form>
@endsection
