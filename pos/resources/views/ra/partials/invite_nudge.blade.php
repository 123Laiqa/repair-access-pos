{{-- 18 Dec build list item 8: Invite button (header, message on hover) and left-menu message (always visible). $where: header | nav --}}
@php
    $raInviteUser = auth()->user();
    $raInviteShow = \App\Services\RaWallet::invitesOn() && $raInviteUser && $raInviteUser->ra_shop_id && $raInviteUser->ra_status === 'active'
        && in_array($raInviteUser->ra_role, ['owner', 'manager'], true) && !$raInviteUser->ra_support_grant_id;
    // Owner, 19 Dec call: trader shops always get "Invite a shop" (trade invites), even with the credit invite buttons off.
    $raTradeInvite = $raInviteUser && $raInviteUser->ra_shop_id && $raInviteUser->ra_status === 'active' && !$raInviteUser->ra_support_grant_id
        && in_array($raInviteUser->ra_role, ['owner', 'manager'], true) && \Illuminate\Support\Facades\Route::has('ra.trade-invites.index')
        && \App\Services\RaTradeInvites::enabled() && \App\Services\RaTradeInvites::isTrader((int) $raInviteUser->ra_shop_id);
    $raInviteTrader = $raInviteShow && \App\Services\RaWallet::isTrader((int) $raInviteUser->ra_shop_id);
    $raInviteTitle = $raInviteTrader ? 'Invite shops for free' : 'Invite shops and get credit';
    $raInviteText = $raInviteTrader
        ? 'Shops you invite use the POS free and buy only from you.'
        : 'Get credit for your subscriptions for every shop that joins.';
@endphp
@if($raTradeInvite && $where === 'header')
<a class="btn small ra-trade-invite-btn" data-header-trade-invite href="{{ route('ra.trade-invites.index') }}#invite" title="Invite shops to buy from you. They use the POS free.">✉ Invite a shop</a>
@elseif($raInviteShow)
@if($where === 'header')
<span class="ra-invite-wrap"><a class="btn light small ra-invite-btn" href="{{ route('ra.invite') }}" aria-describedby="ra-invite-tip">Invite</a>
<span class="ra-invite-tip" id="ra-invite-tip" role="tooltip"><b>{{ $raInviteTitle }}</b> {{ $raInviteText }} <a href="{{ route('ra.invite') }}">See more</a></span></span>
<style>.ra-invite-wrap{position:relative;display:inline-flex}.ra-invite-tip{display:none;position:absolute;right:0;top:calc(100% + 6px);z-index:220;width:min(260px,80vw);background:#fff;border:1px solid #d6e0ea;border-radius:12px;box-shadow:0 12px 30px #10264126;padding:10px;font-size:13px;color:#4c5e6b}.ra-invite-tip b{display:block;color:#102641}.ra-invite-wrap:hover .ra-invite-tip,.ra-invite-wrap:focus-within .ra-invite-tip{display:block}@media(max-width:610px){.ra-invite-wrap{display:none}}</style>
@else
<div class="ra-invite-nav" style="margin:16px 11px 0;padding:12px;border:1px solid var(--stroke);border-radius:13px;background:#fff">
<b style="color:var(--dark)">{{ $raInviteTitle }}</b><p style="margin:4px 0 8px;color:var(--muted);font-size:12px">{{ $raInviteText }}</p>
<a class="btn light small" href="{{ route('ra.invite') }}">See more</a></div>
@endif
@endif
