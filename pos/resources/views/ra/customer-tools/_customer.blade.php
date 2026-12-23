@php
    $ctShop = (int) auth()->user()->ra_shop_id; $ctBoss = in_array(auth()->user()->ra_role, ['owner', 'manager'], true);
    $ctGroups = \App\Services\Customers\RaCustomerGroups::enabled($ctShop) ? \App\Services\Customers\RaCustomerGroups::all($ctShop) : null;
    $ctCredit = \App\Services\Customers\RaStoreCredit::enabled($ctShop) && auth()->user()->ra_role !== 'technician' ? \App\Services\Customers\RaStoreCredit::balance($ctShop, (int) $customer->id) : null;
    $ctRow = \Illuminate\Support\Facades\DB::table('ra_customers')->where('ra_shop_id', $ctShop)->where('id', $customer->id)->first(['ra_customer_group_id', 'price_list_id']);
    $ctGroup = $ctGroups?->firstWhere('id', $ctRow->ra_customer_group_id ?? 0);
    $ctAccounts = $ctBoss && $ctGroup && $ctGroup->terms_days && !$ctGroup->bill_to_customer_id && ($tc = app(\App\Services\RaTradeCredit::class))->enabled($ctShop) && !$tc->account($ctShop, (int) $customer->id);
@endphp
@if($ctGroups !== null || $ctCredit !== null)
<section class="card" id="customer-group"><h2>{{ $ctGroups !== null ? 'Group' : 'Store credit' }}{{ $ctGroups !== null && $ctCredit !== null ? ' and store credit' : '' }}</h2>
@if($ctGroups !== null)
@if($ctBoss && $ctGroups->isNotEmpty())<form method="POST" action="{{ route('ra.customer-groups.assign') }}"><div class="actions" style="align-items:end">@csrf<input type="hidden" name="customer" value="{{ $customer->id }}">
<div class="field" style="margin:0;min-width:200px"><label for="ct-g">Customer group</label><select id="ct-g" name="to"><option value="">No group</option>@foreach($ctGroups as $g)<option value="{{ $g->id }}" @selected($ctGroup?->id === $g->id)>{{ $g->name }}</option>@endforeach</select></div><button class="btn soft">Save group</button></div></form>
@elseif($ctBoss)<p>You have no groups yet. <a href="{{ route('ra.customer-groups') }}">Make a group</a></p>
@else<p>{{ $ctGroup?->name ?? 'Not in a group' }}</p>@endif
@if($ctGroup && !empty($ctRow->price_list_id))<p class="tiny">This customer has their own price list, so that is used instead of the group’s prices.</p>@endif
@if($ctAccounts)<form method="POST" action="{{ route('ra.credit-accounts.store') }}" style="margin-top:10px">@csrf<input type="hidden" name="customer_id" value="{{ $customer->id }}"><input type="hidden" name="terms_days" value="{{ $ctGroup->terms_days }}">@if($ctGroup->limit_pence !== null)<input type="hidden" name="limit" value="{{ number_format($ctGroup->limit_pence / 100, 2, '.', '') }}">@endif<input type="hidden" name="block_when_overdue" value="1">
<button class="btn soft">Open a credit account: {{ $ctGroup->terms_days }} days{{ $ctGroup->limit_pence !== null ? ', up to £'.number_format($ctGroup->limit_pence / 100, 2) : '' }}</button></form>@endif
@endif
@if($ctCredit !== null)<p style="margin:14px 0 0">Store credit: <b>£{{ number_format($ctCredit / 100, 2) }}</b> · <a href="{{ route('ra.store-credit.show', $customer->id) }}">{{ $ctBoss ? 'History, add or take off' : 'History' }}</a></p>@endif
</section>
@endif
