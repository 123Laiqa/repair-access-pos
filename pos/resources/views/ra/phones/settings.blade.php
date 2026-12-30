@extends('ra.layout')
@section('title', 'Phone settings')
@section('topbar', 'Phone settings')
@section('content')
<div class="pagehead"><div><h1>Phone settings</h1><p class="sub">How your shop works with phones, and what each manager can do.</p></div></div>
@include('ra.phones._nav')
<form method="post" action="{{ route('ra.phones.settings.save') }}">@csrf
<div class="card"><h2>How the shop works</h2><div class="ph-grid">
@foreach(\App\Services\Phones\PhoneRules::CHOICES as $k => [$n, $c])<div class="field"><label for="p-{{ $k }}">{{ $n }}</label><select id="p-{{ $k }}" name="{{ $k }}">@foreach($c as $v => $t)<option value="{{ $v }}" @selected(old($k, $rules[$k]) === $v)>{{ $t }}</option>@endforeach</select></div>@endforeach
@foreach(\App\Services\Phones\PhoneRules::MORE as $k => [$n, $c])<div class="field"><label for="p-{{ $k }}">{{ $n }}</label><select id="p-{{ $k }}" name="{{ $k }}">@foreach($c as $v => $t)<option value="{{ $v }}" @selected((string) old($k, $rules[$k]) === (string) $v)>{{ $t }}</option>@endforeach</select></div>@endforeach
<div class="field"><label for="p-cu">Customer shown first on a bulk sale</label><input id="p-cu" name="customer" list="p-cl" maxlength="300" autocomplete="off" placeholder="Nobody" value="{{ old('customer', $first ? $first->name.($first->phone ? ' · '.$first->phone : '').' · #'.$first->id : '') }}"><datalist id="p-cl">@foreach($customers as $p)<option value="{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }} · #{{ $p->id }}">@endforeach</datalist></div>
<div class="field"><label for="p-ct">Country on a new account</label><input id="p-ct" name="country" maxlength="60" placeholder="None" value="{{ old('country', $rules['country']) }}"></div>
<div class="field"><label for="p-st">Sale type shown first</label><select id="p-st" name="sale_type">@foreach(\App\Services\Phones\PhoneTrade::SALE_TYPES as $t)<option @selected(old('sale_type', $rules['sale_type']) === $t)>{{ $t }}</option>@endforeach</select></div>
<div class="field"><label for="p-lb">Print labels when phones or repairs are added</label><select id="p-lb" name="labels"><option value="yes">By itself</option><option value="no" @selected(old('labels', $rules['labels']) === 'no')>Only when asked</option></select></div>
<div class="field"><label for="p-ls">Label size shown first</label><select id="p-ls" name="label_size">@foreach($sizes as $k => $l)<option value="{{ $k }}" @selected(old('label_size', $rules['label_size']) === (string) $k)>{{ $l['name'] }}</option>@endforeach</select></div>
<div class="field"><label for="p-vd">A customer should buy again within (days)</label><input id="p-vd" name="visit_days" type="number" min="1" max="365" required value="{{ old('visit_days', $rules['visit_days']) }}"></div></div></div>
<div class="card"><h2>What each manager can do</h2>@if($people->isEmpty())<p>You have no managers yet. <a href="{{ route('ra.staff') }}">Add staff</a>, then set this here.</p>@else
<p class="tiny">You can always do everything. Untick what a manager should not do.</p>
<div class="table-wrap"><table class="ph-list"><thead><tr><th></th>@foreach($people as $p)<th style="text-align:center">{{ $p->name }}</th>@endforeach</tr></thead><tbody>
@foreach(\App\Services\Phones\PhoneRules::TICKS as $k => $t)<tr><td>{{ $t }}</td>@foreach($people as $p)<td style="text-align:center"><input type="checkbox" style="width:22px;height:22px" name="may[{{ $p->id }}][{{ $k }}]" value="1" aria-label="{{ $p->name }}: {{ $t }}" @checked(!in_array($k, $off[$p->id] ?? [], true))></td>@endforeach</tr>@endforeach</tbody></table></div>@endif</div>
<button class="btn">Save</button> <a class="btn soft" href="{{ route('ra.accounts.wording') }}">Logo, bank details and terms</a></form>
@endsection
