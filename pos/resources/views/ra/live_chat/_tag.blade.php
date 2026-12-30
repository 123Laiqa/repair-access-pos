{{-- Website live chat on a shop-website page built outside the storefront template. Nothing unless this shop's chat is on for this address. --}}
@if(\App\Support\StorefrontTenant::bound() && \App\Services\RaLiveChat::liveFor(\App\Support\StorefrontTenant::shop()))<script @isset($nonce) nonce="{{ $nonce }}" @endisset src="/storefront/account/chat/widget.js" defer></script>@endif
