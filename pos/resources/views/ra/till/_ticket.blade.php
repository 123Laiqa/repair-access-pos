@php($X = \App\Services\Till\RaTillExtras::class)
@php($txDue = $X::repairDue($ticket))
@foreach($X::repairReceipts((int) $ticket->id) as $x)<p><b>Taken at the till:</b> £{{ number_format($x->price_pence / 100, 2) }}, <a href="{{ route('ra.sales.show', $x->ra_sale_id) }}">receipt #RA-{{ str_pad($x->ra_sale_id, 6, '0', STR_PAD_LEFT) }}</a></p>@endforeach
@php($txDeposit = $txDue === (int) $ticket->quote_pence ? \App\Services\Staff\RaAccountTools::deposit((int) $ticket->ra_shop_id, (int) $ticket->quote_pence, $txDue) : 0)
@if(in_array(auth()->user()->ra_role, ['owner', 'manager', 'cashier'], true) && $X::repairProblem($ticket) === null)<p>@if($txDeposit && $txDeposit < $txDue)<a class="btn small" href="{{ route('ra.checkout', ['repair' => $ticket->id, 'take' => 'deposit']) }}">Take £{{ number_format($txDeposit / 100, 2) }} deposit</a>
@endif
<a class="btn soft small" href="{{ route('ra.checkout', ['repair' => $ticket->id]) }}">Take £{{ number_format($txDue / 100, 2) }} at the till</a></p>@endif
