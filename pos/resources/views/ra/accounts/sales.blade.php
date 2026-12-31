@extends('ra.layout')
@php $raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'sales', 'Sales list'); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); $list = $page->getCollection(); $money = ['amount', 'discount', 'total', 'due']; $shopName = \Illuminate\Support\Facades\DB::table('ra_shops')->where('id', auth()->user()->ra_shop_id)->value('name'); @endphp
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">{{ number_format($page->total()) }} {{ $page->total() === 1 ? 'sale' : 'sales' }}</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.sale') }}">Bulk sale</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._bar', ['n' => $rows, 'keep' => [], 'choices' => ['imei' => ['IMEI', 'text', $imei], 'from' => ['From', 'date', $from], 'to' => ['To', 'date', $to]]])
<div class="card pl-card"><div class="table-wrap pl-w"><table class="ph-list pl-t"><thead><tr>@foreach($columns as $k => $c)<th @class(['ph-num' => in_array($k, $money) || $k === 'items'])>{{ $c[0] }}</th>@endforeach<th class="ph-hide pl-end">Actions</th></tr></thead><tbody>
@forelse($list as $s)<tr>@foreach($columns as $k => $c)
@if($k === 'id')<td><a href="{{ route('ra.sales.show', $s->id) }}">#{{ $s->id }}</a>@if($sent->has($s->id))@php $z = $sent[$s->id]->last(); @endphp<div class="tiny" style="white-space:nowrap">{{ $z->how === 'email' ? 'Emailed' : ($z->how === 'group' ? 'Group opened' : 'WhatsApp opened') }} {{ \Carbon\Carbon::parse($z->created_at)->format('d M') }}</div>@endif</td>@elseif($k === 'created_at')<td class="pl-one">{{ \Carbon\Carbon::parse($s->created_at, 'UTC')->setTimezone('Europe/London')->format('d M y, H:i') }}</td>@elseif(in_array($k, $money))<td class="ph-num">{{ $s->$k ? $m((int) $s->$k) : '' }}</td>
@elseif($k === 'items')<td class="ph-num">{{ $s->items }}</td>@elseif($k === 'company')<td>{{ $s->company ?? 'Walk-in' }}</td>@elseif($k === 'note')<td>{{ \Illuminate\Support\Str::limit((string) $s->note, 60) }}</td>@else<td>{{ $s->$k }}</td>@endif
@endforeach
@php $send = fn ($how) => ['data-s' => $s->id, 'data-e' => $s->email, 'data-p' => $s->phone, 'data-g' => ($s->grp ?? '') !== '' ? 1 : '', 'data-how' => $how, 'data-l' => $s->language ?? '']; $show = route('ra.sales.show', $s->id);
$do = array_values(array_filter([['Print receipt', $show.'?print=1', 'receipt', ['new' => 1]], ['Invoice on A4', route('ra.accounts.pdf', $s->id), 'page', ['new' => 1]], ['Email the PDF', null, 'mail', $send('pdf')], ['View', $show, 'eye', []], $fix && $s->phones > 0 ? ['Correct this sale', route('ra.phones.correct', $s->id), 'pen', []] : null,
 $fix && $s->phones > 0 ? ['Take it back', route('ra.phones.return', ['kind' => 'customer', 'sale' => $s->id]), 'back', []] : null, ['Excel with IMEIs', route('ra.accounts.excel', $s->id), 'sheet', []], ['Email the Excel', null, 'send', $send('excel')], ['Send on WhatsApp', null, 'chat', $send('whatsapp')]]));
// The old POS has these in the same order, with "Edit" and "Delete" where our two safe ways to change a finished sale stand. Only the words change.
$do = \App\Services\Phones\OldTradePages::buttons(auth()->user(), 'sales-row', $do, true); @endphp
<td class="ph-hide pl-end">@include('ra.phones._do', ['do' => $do])</td></tr>
@empty<tr><td colspan="{{ count($columns) + 1 }}">No sales match.</td></tr>@endforelse</tbody>
<tfoot>@if($list->isNotEmpty())<tr>@foreach($columns as $k => $c)<td class="ph-num">@if($k === 'items'){{ $list->sum('items') }}@elseif(in_array($k, $money)){{ $m((int) $list->sum($k)) }}@endif</td>@endforeach<td class="ph-hide pl-end"></td></tr>@endif
<tr class="pl-s ph-hide">@foreach($columns as $k => $c)<td>@if($c[1])<input form="pl-f" name="f[{{ $k }}]" value="{{ $f[$k] ?? '' }}" maxlength="80" placeholder="Search" aria-label="Search {{ $c[0] }}">@endif</td>@endforeach<td class="pl-end"></td></tr></tfoot></table></div>@include('ra.phones._foot', ['list' => $page])</div>
@include('ra.accounts._send')
@endsection
