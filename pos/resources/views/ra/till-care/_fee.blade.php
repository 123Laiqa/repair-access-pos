{{-- Restocking fee on one approved return. An agreed fee is always shown, even if the switch is off. --}}
@if($open && \App\Services\Till\RaTillCare::enabled((int) auth()->user()->ra_shop_id))
@php($raFeeUsual = $fee ?: (int) round($gross * \App\Services\Till\RaTillCare::settings((int) auth()->user()->ra_shop_id)->restock_bps / 10000))
<details style="border:1px solid var(--stroke);border-radius:10px;padding:10px 14px;margin:10px 0"><summary style="cursor:pointer;font-weight:600">Restocking fee{{ $fee ? ': £'.number_format($fee / 100, 2) : ' (optional)' }}</summary>
<form method="POST" action="{{ route('ra.till-care.fee', $item->id) }}">@csrf
<p class="tiny">Kept by the shop and taken off the refund. Never on a faulty item, or where the law gives a full refund, such as most online orders cancelled within 14 days.</p>
<label for="raFee{{ $item->id }}">Fee (£)</label><input id="raFee{{ $item->id }}" name="fee" type="number" min="0" max="{{ number_format(max(0, $gross - 1) / 100, 2, '.', '') }}" step="0.01" inputmode="decimal" value="{{ number_format($raFeeUsual / 100, 2, '.', '') }}" required>
<label for="raFeeWhy{{ $item->id }}">Reason</label><input id="raFeeWhy{{ $item->id }}" name="reason" minlength="3" maxlength="200" required placeholder="Opened, changed their mind">
<label style="display:flex;gap:10px;align-items:center;min-height:44px"><input type="checkbox" name="agreed" value="1" required style="width:20px;height:20px;min-height:0;flex:none"> The item is not faulty and the customer agreed</label>
<button class="btn soft">Save fee</button></form></details>
@elseif($fee)<p class="tiny">A restocking fee of £{{ number_format($fee / 100, 2) }} is kept by the shop and already taken off.</p>@endif
