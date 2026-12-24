{{-- A plain drawn device: phone, tablet, laptop, watch or console. No maker's picture or mark is used. --}}
@php
    $c = [['#a9cdff', '#2583eb', '#e3efff'], ['#ffd9bd', '#f3935f', '#fcece2'], ['#c9e8dc', '#4fae92', '#e2f2ed'], ['#ded5ff', '#8f7ae6', '#eeebfd'], ['#ffe5a0', '#eeb83c', '#fcf4dc'], ['#ffc6d3', '#e4738b', '#fceaee'], ['#c5d3e8', '#6d8bb0', '#e7edf5'], ['#c3eefc', '#41b2dc', '#e1f4fb']][($n ?? 0) % 8];
    $g = 'rpd'.($n ?? 0).($type ?? 'phone').($k ?? '');
    [$w, $h, $rx] = ['phone' => [48, 100, 9], 'tablet' => [74, 100, 8], 'laptop' => [104, 66, 6], 'watch' => [52, 60, 15], 'console' => [104, 46, 21]][$type ?? 'phone'] ?? [48, 100, 9];
@endphp
<svg viewBox="-2 -2 {{ $w + 4 }} {{ $h + 4 }}" class="{{ $class ?? '' }}" aria-hidden="true"><defs><linearGradient id="{{ $g }}" x1="0" y1="0" x2="1" y2="1"><stop stop-color="{{ $c[0] }}"/><stop offset="1" stop-color="{{ $c[1] }}"/></linearGradient></defs>
<rect width="{{ $w }}" height="{{ $h }}" rx="{{ $rx }}" fill="url(#{{ $g }})" stroke="#122c49" stroke-width="2.4"/>@if(($type ?? 'phone') === 'phone' && ($dot ?? false))<circle cx="24" cy="8" r="2.4" fill="#122c49"/>@elseif(($type ?? 'phone') === 'phone')<rect x="17" y="6" width="14" height="4" rx="2" fill="#122c49"/>@elseif($type === 'laptop')<path d="M-1 66h106" stroke="#122c49" stroke-width="4" stroke-linecap="round"/>@elseif($type === 'console')<circle cx="24" cy="23" r="8" fill="#ffffff66"/><circle cx="80" cy="23" r="8" fill="#ffffff66"/>@endif</svg>
