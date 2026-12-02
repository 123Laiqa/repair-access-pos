@extends('ra.layout')
@section('title','Wholesale Launch Readiness')
@section('content')
<div style="max-width:1120px;margin:0 auto;padding:25px 12px 50px">
 <div style="color:#2178e6;font-size:11px;letter-spacing:1.6px;font-weight:800">W58 / SUPERADMIN</div>
 <h1 style="color:#0d2c51;font-size:30px;margin:8px 0 12px;font-weight:800">Wholesale Operations &amp; Launch Readiness</h1><p><a href="{{ route('ra.wholesale.images.review') }}">Review supplier product images →</a></p>
 <p style="color:#516988;line-height:1.65">Live database counts and an explicit outstanding-risk checklist. <strong>This report does not certify production readiness.</strong> Counts are point-in-time snapshots; manual records and supplier-reported quantities are not proof of delivery, sale, settlement or warehouse stock.</p>
 <h2 style="margin:25px 0 12px;color:#0b2b51;font-size:18px">Operational snapshot</h2>
 <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(215px,1fr));gap:12px">
 @foreach($metrics as $m)
  <div style="background:#fff;border:1px solid #d8e5f3;border-radius:14px;padding:16px">
   <div style="font-size:12px;line-height:1.4;color:#55708e;min-height:34px">{{ $m['label'] }}</div>
   <div style="font-size:28px;font-weight:800;color:#082c53;margin-top:7px">{{ $m['count']===null ? 'N/A' : number_format($m['count']) }}</div>
   @if($m['count']===null)<span style="font-size:11px;color:#8b5c36">Source table unavailable or unreadable</span>@endif
  </div>
 @endforeach
 </div>
 <h2 style="margin:30px 0 12px;color:#0b2b51;font-size:18px">Outstanding launch blockers / required QA</h2>
 <div style="display:grid;gap:11px">
 @foreach($checks as $c)
  <div style="background:#fff;border:1px solid #d8e5f3;border-radius:14px;padding:17px 20px">
   <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
    <strong style="color:#0d2e54">{{ $c['title'] }}</strong>
    <span style="font-size:12px;color:#925d19;background:#fff5e4;padding:5px 9px;border-radius:15px">{{ $c['status'] }}</span>
   </div>
   <p style="font-size:13px;color:#546b87;line-height:1.6;margin:10px 0 0">{{ $c['detail'] }}</p>
  </div>
 @endforeach
 </div>
 <p style="color:#607b97;font-size:12px;line-height:1.6;margin-top:19px">Information source: current app tables, with no mutation, queue jobs, exports or accounting postings. The checklist represents known unresolved work rather than automatic testing.</p>
</div>
@endsection
