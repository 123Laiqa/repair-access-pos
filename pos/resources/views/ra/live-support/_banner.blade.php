@php($raLiveSession = \App\Services\RaLiveSupport::enabled() && \App\Services\RaLiveSupport::canShare(auth()->user()) ? app(\App\Services\RaLiveSupport::class)->current(auth()->user()) : null)
@if($raLiveSession)
@php($raLiveHidden = \App\Services\RaLiveSupport::hiddenRoute(request()->route()?->getName()))
<div class="ra-ls-bar {{ $raLiveSession->status }}" role="status" data-ra-ls data-ra-sensitive
     data-frame-url="{{ route('ra.live_support.frame', $raLiveSession->id) }}" data-token="{{ csrf_token() }}"
     data-hidden="{{ $raLiveHidden ? '1' : '0' }}" data-state="{{ $raLiveSession->status }}">
    <span class="ra-ls-dot" aria-hidden="true"></span>
    <span data-ra-ls-text>
        @if($raLiveSession->status === 'live')
            {{ ($raLiveViewer = \Illuminate\Support\Facades\DB::table('users')->where('id', $raLiveSession->viewer_id)->value('name')) ? $raLiveViewer . ' from Soft Access' : 'Soft Access support' }} can see this POS page (view only).
        @else
            Live help is ready. Waiting for Soft Access support to enter your code.
        @endif
        @if($raLiveHidden)<b>This page is hidden from support.</b>@endif
    </span>
    <a href="{{ route('ra.live_support') }}">Details</a>
    <form method="POST" action="{{ route('ra.live_support.stop', $raLiveSession->id) }}">@csrf<button class="btn small" type="submit">Stop sharing</button></form>
</div>
<style>
.ra-ls-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin:0 0 16px;padding:10px 14px;border-radius:10px;background:#fff7e6;border:1px solid #f5c26b;color:#7a4b00;font-size:14px}
.ra-ls-bar.live{background:#fdecec;border-color:#f0a3a3;color:#8a1f1f}
.ra-ls-bar [data-ra-ls-text]{flex:1 1 260px}
.ra-ls-bar form{margin:0}
.ra-ls-bar a{color:inherit;font-weight:600}
.ra-ls-dot{width:10px;height:10px;border-radius:50%;background:#e59400;flex:0 0 10px}
.ra-ls-bar.live .ra-ls-dot{background:#d92d20;animation:ra-ls-pulse 1.6s infinite}
@keyframes ra-ls-pulse{50%{opacity:.35}}
@media (prefers-reduced-motion:reduce){.ra-ls-bar.live .ra-ls-dot{animation:none}}
</style>
<script>@include('ra.live-support.script')</script>
@endif
