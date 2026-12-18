{{-- Shared trade order history: $orders (paginator), $filters, $side ('buyer' | 'trader'), $action (filter form URL) --}}
@php $money = fn ($p) => '£'.number_format($p / 100, 2); $lineNames = ['part' => 'Parts', 'accessory' => 'Accessories', 'device' => 'Devices']; $statuses = \App\Services\RaTradeBuying::STATUSES; @endphp
<style>.th-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;align-items:end;margin-bottom:12px}.th-time{list-style:none;padding:0;margin:6px 0}.th-time li{font-size:13px;margin:2px 0}.th-actions{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.th-actions form{margin:0}</style>
<form method="get" action="{{ $action }}" class="th-filters" id="th-filters">
<div class="field"><label for="th-ref">Order reference</label><input id="th-ref" name="ref" maxlength="13" placeholder="#123" value="{{ request('ref') }}"></div>
<div class="field"><label for="th-status">Status</label><select id="th-status" name="status"><option value="">All</option>@foreach($statuses as $k => $label)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label for="th-from">From</label><input id="th-from" type="date" name="from" value="{{ $filters['from'] }}"></div>
<div class="field"><label for="th-to">To</label><input id="th-to" type="date" name="to" value="{{ $filters['to'] }}"></div>
<div class="field th-actions"><button class="btn small" type="submit">Filter</button><a class="btn small secondary" href="{{ $action }}">Clear</a></div>
</form>
<p class="tiny" id="th-count">{{ $orders->total() }} {{ $orders->total() === 1 ? 'order' : 'orders' }}</p>
@forelse($orders as $o)
<div class="card th-order" style="margin:8px 0">
<strong>{{ \App\Services\RaTradeBuying::ref($o->id) }}</strong> · {{ $side === 'buyer' ? $o->trader_name : $o->buyer_name }}
<span class="pill {{ $o->status === 'accepted' ? 'approved' : ($o->status === 'requested' ? 'pending' : 'rejected') }}">{{ $statuses[$o->status] ?? $o->status }}</span>
@if($o->price_list_name)<span class="tiny">· {{ $o->price_list_name }}</span>@endif
<div class="table-wrap"><table><thead><tr><th>Item</th><th>Type</th><th>Qty</th><th>Each</th><th>Total</th></tr></thead><tbody>
@foreach($o->lines as $ln)<tr><td>{{ $ln->name }} <span class="tiny">{{ $ln->sku }}</span></td><td>{{ $lineNames[$ln->line] ?? $ln->line }}</td><td>{{ $ln->quantity }}</td><td>{{ $money($ln->unit_price_pence) }}</td><td>{{ $money($ln->line_total_pence) }}</td></tr>@endforeach
<tr><td colspan="4"><strong>Order total</strong></td><td><strong>{{ $money($o->total_pence) }}</strong></td></tr>
</tbody></table></div>
<ul class="th-time">@foreach($o->timeline as $ev)<li>{{ \Illuminate\Support\Carbon::parse($ev['at'])->format('j M Y H:i') }} · {{ $ev['what'] }}@if($ev['note']) — “{{ $ev['note'] }}”@endif</li>@endforeach</ul>
@if($o->status === 'accepted' && \App\Services\RaWallet::walletOn())
@php $raPay = \App\Services\RaWallet::payment((int) $o->id); @endphp
@if($raPay && $raPay->status === 'paid')<p><span class="pill approved">Paid</span> <span class="tiny">{{ \Illuminate\Support\Carbon::parse($raPay->paid_at)->format('j M Y H:i') }}@if($side === 'trader') · commission {{ $money($raPay->commission_pence) }}, you receive {{ $money($raPay->net_pence) }}@endif</span></p>
@elseif($side === 'buyer')
@php $raWhy = \App\Services\RaWallet::payBlocker($o); @endphp
@if($raWhy === null)<form method="post" action="{{ route('ra.wallet.trade-pay', $o->id) }}" class="th-actions">@csrf<button class="btn small primary" type="submit">Pay {{ $money($o->total_pence) }} by card</button><span class="tiny">Paid straight to your supplier through Stripe.</span></form>
@else<p class="tiny">{{ $raWhy }}</p>@endif
@endif
@endif
@if($o->status === 'requested')
@if($side === 'trader')
<form method="post" action="{{ route('ra.trade-buying.decide', $o->id) }}" class="th-actions">@csrf
<input name="trader_note" maxlength="1000" placeholder="Note to the shop (optional)" aria-label="Note to the shop">
<button class="btn small" name="decision" value="accepted" type="submit">Accept</button>
<button class="btn small secondary" name="decision" value="rejected" type="submit">Decline</button></form>
@else
<form method="post" action="{{ route('ra.trade-buying.cancel', $o->id) }}">@csrf<button class="btn small secondary" type="submit">Cancel order</button></form>
@endif
@endif
</div>
@empty<p class="empty">No orders match.</p>@endforelse
{{ $orders->links() }}
