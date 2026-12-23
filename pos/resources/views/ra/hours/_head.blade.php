{{-- Heading, tabs and shared styles for the Staff hours pages. $tab, $title, $intro --}}
@php($hrRole = auth()->user()->ra_role)
<style>
.hr-tabs{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 18px}.hr-tabs a{padding:9px 15px;border-radius:10px;border:1px solid var(--stroke);background:#fff;color:#33516f;font-weight:700;text-decoration:none}
.hr-tabs a[aria-current=page]{background:var(--brand);border-color:var(--brand);color:#fff}
.hr-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:18px;align-items:start}.hr-grid>.card{margin:0;min-width:0}
.hr-now{font-size:26px;font-weight:800;margin:4px 0;color:#122c49}.hr-big{min-height:54px;font-size:17px;flex:1 1 150px}
.hr-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.hr-week{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0 0 14px}
.hr-filter{display:flex;gap:12px;flex-wrap:wrap;align-items:end;margin:0 0 14px}.hr-filter .field{margin:0;min-width:150px}
.hr-num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}.hr-warn{color:#8a4b00;font-weight:700}
.hr-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:0 0 18px}.hr-stats div{border:1px solid var(--stroke);border-radius:12px;background:#fff;padding:14px}
.hr-stats span{display:block;font-size:12.5px;color:#56697e;font-weight:700}.hr-stats strong{display:block;font-size:22px;margin-top:4px;color:#122c49}
.hr-line{border:1px solid var(--stroke);border-radius:12px;padding:14px;margin:0 0 12px;background:#fff}.hr-line h3{margin:0;font-size:17px}
</style>
<div class="pagehead"><div><div class="eyebrow">Staff</div><h1>{{ $title }}</h1><p class="sub">{{ $intro }}</p></div></div>
<nav class="hr-tabs" aria-label="Staff hours pages">
@foreach([['mine', 'My hours', 'ra.hours', true], ['team', 'Timesheets', 'ra.hours.team', in_array($hrRole, ['owner', 'manager'], true)], ['productivity', 'Productivity', 'ra.hours.productivity', in_array($hrRole, ['owner', 'manager'], true)],
 ['pay', 'Pay', 'ra.hours.pay', $hrRole === 'owner'], ['activity', 'Activity log', 'ra.hours.activity', $hrRole === 'owner']] as [$k, $label, $to, $show])
@if($show)<a href="{{ route($to) }}" @if($tab === $k) aria-current="page" @endif>{{ $label }}</a>@endif
@endforeach
</nav>
