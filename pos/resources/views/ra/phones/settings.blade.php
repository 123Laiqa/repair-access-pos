@extends('ra.layout')
@php
// A shop that is matched to its old POS sees the old "Settings" words on the settings both have, those first and in the old order (OldRepairPages). Everybody else sees ours, as before.
$R = \App\Services\Phones\OldRepairPages::class; $old = $R::on(auth()->user()); $w = fn (string $ours) => $R::say(auth()->user(), $ours, 'settings');
$C = \App\Services\Phones\PhoneRules::CHOICES; $M = \App\Services\Phones\PhoneRules::MORE;
$raOrder = $R::order(auth()->user(), [...array_keys($C), ...array_keys($M), 'customer', 'country', 'sale_type', 'labels', 'label_size', 'visit_days'], $R::SETTINGS);
@endphp
@section('title', $w('Phone settings'))
@section('topbar', $w('Phone settings'))
@section('content')
<div class="pagehead"><div><h1>{{ $w('Phone settings') }}</h1><p class="sub">How your shop works with phones, and what each manager can do.</p></div></div>
@include('ra.phones._nav')
<form method="post" action="{{ route('ra.phones.settings.save') }}">@csrf
<div class="card"><h2>How the shop works</h2><div class="ph-grid">
@php $raReach = $old ? ['Note on a bulk sale' => 'Here this asks for a note on every bulk sale, with or without a device.', 'Searching accessories on a bulk sale' => 'Here this is for the accessory search on a bulk sale.'] : []; @endphp
@foreach($raOrder as $k)
@if(isset($C[$k]))<div class="field"><label for="p-{{ $k }}">{{ $w($C[$k][0]) }}</label><select id="p-{{ $k }}" name="{{ $k }}">@foreach($R::setting(auth()->user(), $k, $C[$k][1]) as $v => $t)<option value="{{ $v }}" @selected(old($k, $rules[$k]) === $v)>{{ $t }}</option>@endforeach</select>@if(isset($raReach[$C[$k][0]]))<small class="tiny" style="display:block">{{ $raReach[$C[$k][0]] }}</small>@endif</div>
@elseif(isset($M[$k]))<div class="field"><label for="p-{{ $k }}">{{ $w($M[$k][0]) }}</label><select id="p-{{ $k }}" name="{{ $k }}">@foreach($R::setting(auth()->user(), $k, $M[$k][1]) as $v => $t)<option value="{{ $v }}" @selected((string) old($k, $rules[$k]) === (string) $v)>{{ $t }}</option>@endforeach</select>@if(isset($raReach[$M[$k][0]]))<small class="tiny" style="display:block">{{ $raReach[$M[$k][0]] }}</small>@endif</div>
@elseif($k === 'customer')<div class="field"><label for="p-cu">Customer shown first on a bulk sale</label><input id="p-cu" name="customer" list="p-cl" maxlength="300" autocomplete="off" placeholder="Nobody" value="{{ old('customer', $first ? $first->name.($first->phone ? ' · '.$first->phone : '').' · #'.$first->id : '') }}"><datalist id="p-cl">@foreach($customers as $p)<option value="{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }} · #{{ $p->id }}">@endforeach</datalist></div>
@elseif($k === 'country')<div class="field"><label for="p-ct">{{ $w('Country on a new account') }}</label><input id="p-ct" name="country" maxlength="60" placeholder="None" value="{{ old('country', $rules['country']) }}"></div>
@elseif($k === 'sale_type')<div class="field"><label for="p-st">Sale type shown first</label><select id="p-st" name="sale_type">@foreach(\App\Services\Phones\PhoneTrade::SALE_TYPES as $t)<option @selected(old('sale_type', $rules['sale_type']) === $t)>{{ $t }}</option>@endforeach</select></div>
@elseif($k === 'labels')<div class="field"><label for="p-lb">Print labels when phones or repairs are added</label><select id="p-lb" name="labels"><option value="yes">By itself</option><option value="no" @selected(old('labels', $rules['labels']) === 'no')>Only when asked</option></select></div>
@elseif($k === 'label_size')<div class="field"><label for="p-ls">Label size shown first</label><select id="p-ls" name="label_size">@foreach($sizes as $z => $l)<option value="{{ $z }}" @selected(old('label_size', $rules['label_size']) === (string) $z)>{{ $l['name'] }}</option>@endforeach</select></div>
@elseif($k === 'visit_days')<div class="field"><label for="p-vd">A customer should buy again within (days)</label><input id="p-vd" name="visit_days" type="number" min="1" max="365" required value="{{ old('visit_days', $rules['visit_days']) }}"></div>
@endif @endforeach</div></div>
<div class="card"><h2>What each manager can do</h2>@if($people->isEmpty())<p>You have no managers yet. <a href="{{ route('ra.staff') }}">Add staff</a>, then give them a role here.</p>@endif
@php $roles = \App\Services\Phones\PhoneRules::roles((int) auth()->user()->ra_shop_id); @endphp
<p class="tiny">You can always do everything. Untick what a manager should not do, or give them a role and they get what that role may do.</p>
<div class="table-wrap"><table class="ph-list" id="p-may"><thead><tr><th></th>@foreach($roles as $i => $o)<th style="text-align:center"><input name="role[{{ $i }}][name]" maxlength="40" value="{{ $o['name'] }}" aria-label="Name of role {{ $i + 1 }}" style="min-width:120px;text-align:center"></th>@endforeach
@foreach($people as $p)<th style="text-align:center">{{ $p->name }}<select name="role_of[{{ $p->id }}]" data-of="{{ $p->id }}" aria-label="Role of {{ $p->name }}" style="min-width:120px;margin-top:6px"><option value="">Own ticks</option>@foreach($roles as $i => $o)<option value="{{ $i }}" @selected(isset($rules['role_of'][$p->id]) && (int) $rules['role_of'][$p->id] === $i)>{{ $o['name'] }}</option>@endforeach</select></th>@endforeach</tr></thead><tbody>
@foreach(\App\Services\Phones\PhoneRules::TICKS as $k => $t)<tr><td>{{ $t }}</td>@foreach($roles as $i => $o)<td style="text-align:center;background:#f8fbfe"><input type="checkbox" style="width:22px;height:22px" name="role[{{ $i }}][may][{{ $k }}]" value="1" data-role="{{ $i }}" data-k="{{ $k }}" aria-label="{{ $o['name'] }}: {{ $t }}" @checked(!in_array($k, $o['off'], true))></td>@endforeach
@foreach($people as $p)<td style="text-align:center"><input type="checkbox" style="width:22px;height:22px" name="may[{{ $p->id }}][{{ $k }}]" value="1" data-who="{{ $p->id }}" data-k="{{ $k }}" aria-label="{{ $p->name }}: {{ $t }}" @checked(!in_array($k, $off[$p->id] ?? [], true))></td>@endforeach</tr>@endforeach</tbody></table></div>
<script>(function(){var t=document.getElementById('p-may');function f(){t.querySelectorAll('[data-of]').forEach(function(s){t.querySelectorAll('[data-who="'+s.dataset.of+'"]').forEach(function(c){c.disabled=s.value!=='';if(s.value!=='')c.checked=t.querySelector('[data-role="'+s.value+'"][data-k="'+c.dataset.k+'"]').checked})})}t.addEventListener('change',f);f()})()</script></div>
<button class="btn">{{ $w('Save') }}</button> <a class="btn soft" href="{{ route('ra.accounts.wording') }}">Logo, bank details and terms</a></form>
@endsection
