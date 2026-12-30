<div style="margin-top:26px">
@if($presetsOn)
<details class="pl-setup"><summary>Set up for what you sell</summary>
<p class="muted">Sets the Parts, Accessories and Device sales switches in one step. Stock, prices and past sales don't change.</p>
<div class="pl-row">@foreach(\App\Services\RaTradeLines::PRESETS as $pk => $pr)
<form method="post" action="{{ route('ra.features.trade_preset') }}">@csrf<input type="hidden" name="preset" value="{{ $pk }}"><button class="btn {{ $tradePreset === $pk ? '' : 'light' }} small" type="submit" @if($tradePreset === $pk) aria-current="true" @endif>{{ $pr['name'] }}</button></form>
@endforeach</div></details>
@endif
@if($hiddenMenu)
<details class="pl-setup" open><summary>Menu buttons you switched off</summary>
@foreach($hiddenMenu as $k => $label)
<form method="POST" action="{{ route('ra.menu.show') }}" class="pl-row">@csrf<input type="hidden" name="key" value="{{ $k }}"><span>{{ $label }}</span><button class="btn light small" type="submit">Show in menu</button></form>
@endforeach</details>
@endif
@if($style !== null)
<details class="pl-setup"><summary>Sidebar size</summary>
<p class="muted">{{ $style === 'full' ? 'Your shop uses the full sidebar, with every page listed.' : 'Your shop uses the short sidebar.' }} You can switch at any time.</p>
<form method="POST" action="{{ route('ra.starter.style') }}" class="pl-row">@csrf<input type="hidden" name="starter" value="{{ $style === 'full' ? 1 : 0 }}"><button class="btn light small" type="submit">{{ $style === 'full' ? 'Use the starter sidebar' : 'Use the full sidebar' }}</button></form></details>
@endif
@if($aiFeatureChat)<p><a class="btn light small" href="{{ route('ra.ai-feature-chat.index') }}">Open POS AI chat</a></p>@endif
</div>
