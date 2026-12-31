@extends('ra.layout')
@section('title', 'Invoice wording')
@section('topbar', 'Invoice wording')
@section('content')
<div class="pagehead"><div><h1>Invoice wording</h1><p class="sub">What customers see at the bottom of an invoice or receipt.</p></div></div>
@include('ra.phones._nav')
@php $o = auth()->user()->ra_role === 'owner';
// A shop that is matched to its old POS sees these boxes under the names and in the order of its old "Settings" (OldRepairPages). Everybody else sees ours, as before.
$R = \App\Services\Phones\OldRepairPages::class; $old = $R::on(auth()->user()); $w = fn (string $ours) => $R::say(auth()->user(), $ours, 'wording'); @endphp
<form class="card" method="post" action="{{ route('ra.accounts.wording.save') }}" enctype="multipart/form-data">@csrf
@if($old)
@php
// box => [our words, the most letters, lines, the grey hint, what is saved now]
$F = ['bank_details' => ['Bank details', 600, 4, 'Bank name, account name, sort code and account number', $s->bank_details], 'payment_note' => ['Payment note', 600, 2, 'For example: please use the invoice number as the reference', $s->payment_note], 'invoice_terms' => ['Invoice terms', 4000, 5, '', $s->invoice_terms], 'receipt_terms' => ['Till receipt terms', 1500, 4, '', $s->receipt_terms]];
if ($more) foreach (['bank_usd' => ['Bank details for sales in dollars', 4, 'Leave empty to show your usual bank details'], 'bank_eur' => ['Bank details for sales in euros', 4, 'Leave empty to show your usual bank details'], 'order_to' => ['Delivery address on orders to suppliers', 3, 'Leave empty to use the branch\'s own address'], 'order_terms' => ['Terms on orders to suppliers', 4, ''], 'repair_terms' => ['Terms on repair booking papers', 4, ''], 'seller_words' => ['What a trade-in seller agrees to', 3, 'For example: I own this device and I am free to sell it']] as $k => [$t, $n, $hint]) $F[$k] = [$t, \App\Services\Phones\PhoneRules::WORDS[$k], $n, $hint, $rules[$k]];
$raFirst = true;
@endphp
@foreach($R::WORDING as $head => $keys)
@php $keys = array_values(array_filter($keys, fn ($k) => isset($F[$k]) || ($more && ($k === 'invoice_title' || ($k === 'logo' && ($o || $logo)))))); @endphp
@continue(!$keys)
<h2 @if(!$raFirst) style="margin-top:22px" @endif>{{ $R::more(auth()->user(), 'wording', $head) ?: $w($head) }}</h2>@php $raFirst = false; @endphp
@foreach($keys as $k)
@if($k === 'logo')@if($logo)<p><img src="{{ $logo }}" alt="Your logo" style="max-height:70px;max-width:260px;border:1px solid var(--stroke);border-radius:8px;padding:6px;background:#fff"></p>@endif
@if($o)<div class="field"><label for="w-logo">{{ $w('Logo') }}</label><input id="w-logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp"></div>@if($logo)<label class="ph-check" style="margin-bottom:14px"><input type="checkbox" name="no_logo" value="1"> Take the logo off</label>@endif @endif
@elseif($k === 'invoice_title')<div class="field"><label for="w-invoice_title">{{ $w('Title on an invoice') }}</label><input id="w-invoice_title" name="invoice_title" maxlength="60" placeholder="Invoice" value="{{ old('invoice_title', $rules['invoice_title']) }}" @readonly(!$o)></div>
@else<div class="field"><label for="w-{{ $k }}">{{ $w($F[$k][0]) }}</label><textarea id="w-{{ $k }}" name="{{ $k }}" maxlength="{{ $F[$k][1] }}" rows="{{ $F[$k][2] }}" placeholder="{{ $F[$k][3] }}" @readonly(!$o)>{{ old($k, $F[$k][4]) }}</textarea>@if($k === 'repair_terms')<small class="tiny" style="display:block">Here these print on the A4 repair booking paper.</small>@endif</div>
@endif
@endforeach
@endforeach
<label class="ph-check"><input type="checkbox" name="show_balance" value="1" @checked($s->show_balance) @disabled(!$o)> Show the previous and new balance on bulk sale invoices</label>
@else
@if($more)<h2>Logo and title</h2>@if($logo)<p><img src="{{ $logo }}" alt="Your logo" style="max-height:70px;max-width:260px;border:1px solid var(--stroke);border-radius:8px;padding:6px;background:#fff"></p>@if($o)<label class="ph-check"><input type="checkbox" name="no_logo" value="1"> Take the logo off</label>@endif @endif
@if($o)<div class="field"><label for="w-logo">{{ $logo ? 'Use another logo' : 'Logo for invoices, receipts, orders and repair papers' }}</label><input id="w-logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp"></div>@endif
<div class="field"><label for="w-invoice_title">Title on an invoice</label><input id="w-invoice_title" name="invoice_title" maxlength="60" placeholder="Invoice" value="{{ old('invoice_title', $rules['invoice_title']) }}" @readonly(!$o)></div><h2>Invoices and receipts</h2>@endif
@foreach([['bank_details', 'Bank details', 600, 4, 'Bank name, account name, sort code and account number'], ['payment_note', 'Payment note', 600, 2, 'For example: please use the invoice number as the reference'], ['invoice_terms', 'Invoice terms', 4000, 5, ''], ['receipt_terms', 'Till receipt terms', 1500, 4, '']] as [$k, $t, $max, $rows, $hint])
<div class="field"><label for="w-{{ $k }}">{{ $t }}</label><textarea id="w-{{ $k }}" name="{{ $k }}" maxlength="{{ $max }}" rows="{{ $rows }}" placeholder="{{ $hint }}" @readonly(!$o)>{{ old($k, $s->$k) }}</textarea></div>
@endforeach
<label class="ph-check"><input type="checkbox" name="show_balance" value="1" @checked($s->show_balance) @disabled(!$o)> Show the previous and new balance on bulk sale invoices</label>
@if($more)<h2 style="margin-top:22px">Other papers</h2>
@foreach([['bank_usd', 'Bank details for sales in dollars', 4, 'Leave empty to show your usual bank details'], ['bank_eur', 'Bank details for sales in euros', 4, 'Leave empty to show your usual bank details'], ['order_to', 'Delivery address on orders to suppliers', 3, 'Leave empty to use the branch\'s own address'], ['order_terms', 'Terms on orders to suppliers', 4, ''], ['repair_terms', 'Terms on repair booking papers', 4, ''], ['seller_words', 'What a trade-in seller agrees to', 3, 'For example: I own this device and I am free to sell it']] as [$k, $t, $n, $hint])
<div class="field"><label for="w-{{ $k }}">{{ $t }}</label><textarea id="w-{{ $k }}" name="{{ $k }}" maxlength="{{ \App\Services\Phones\PhoneRules::WORDS[$k] }}" rows="{{ $n }}" placeholder="{{ $hint }}" @readonly(!$o)>{{ old($k, $rules[$k]) }}</textarea></div>
@endforeach @endif
@endif
@if($o)<button class="btn" style="margin-top:16px">{{ $w('Save') }}</button>@else<p class="tiny">Only the owner can change this.</p>@endif</form>
@endsection
