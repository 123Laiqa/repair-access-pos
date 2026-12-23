{{-- Trade: the three everyday jobs, then the same links sorted by what they are for. $links has already been filtered for this person. --}}
@if($trTop)
<style>.tr3{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin:0 0 20px}.tr3 a{padding:18px;border:1px solid #c5d5e6;border-radius:14px;background:#fff;color:#122c49}.tr3 a:hover{border-color:#1561ba}.tr3 b{display:block;font-size:18px}.tr3 small{font-size:13px;color:#4f657b}.tr3 a:first-child{background:#1561ba;color:#fff}.tr3 a:first-child small{color:#fff}</style>
<nav class="tr3" aria-label="Start here">@foreach($trTop as [$t, $n, $u])<a href="{{ $u }}"><b>{{ $t }}</b><small>{{ $n }}</small></a>@endforeach</nav>
@endif
