{{-- One target. $k, $goal, $done, $pace --}}
@php
    [$gn, $money, $adds, $hint] = \App\Services\Reports\RaShopDashboard::METRICS[$k];
    $sh = fn ($v) => \App\Services\Reports\RaShopReports::show((int) $v, $money ? 'money' : 'int');
    $pc = (int) floor(max(0, $done) * 100 / max(1, $goal));
    $exp = $adds ? $goal * $pace : $goal;
    $state = $pace <= 0 ? '' : ($done >= $goal ? 'Reached' : ($pace >= 1 ? 'Missed' : ($done >= $exp ? 'On track' : 'Behind')));
@endphp
<div class="tg"><div class="tg-h"><b>{{ $gn }}</b>@if($state)<span class="tg-s {{ $state === 'Reached' || $state === 'On track' ? 'ok' : 'low' }}">{{ $state }}</span>@endif</div>
<div class="tg-n"><strong>{{ $sh($done) }}</strong> of {{ $sh($goal) }}</div>
<div class="tg-b" role="img" aria-label="{{ $pc }}% of the target"><i style="width:{{ min(100, $pc) }}%"></i>@if($adds && $pace > 0 && $pace < 1)<u style="left:{{ round($pace * 100, 1) }}%"></u>@endif</div>
<p class="tiny">{{ $pc }}%{{ $adds && $pace > 0 && $pace < 1 ? '. By today you would expect '.$sh($exp) : '' }}{{ $hint ? '. '.$hint : '' }}.</p></div>
