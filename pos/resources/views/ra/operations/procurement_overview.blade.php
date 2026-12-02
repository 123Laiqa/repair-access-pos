@extends('ra.layout')
@section('title','Procurement & Stock Operations')
@section('content')
<div style="max-width:1200px;margin:0 auto">
    <div style="margin-bottom:22px"><div style="color:#237bea;font-size:12px;font-weight:700;letter-spacing:1px">P23 / PROCUREMENT & INVENTORY</div>
      <h1 style="font-size:28px;color:#102d4b;margin:6px 0">Procurement & Stock Operations</h1>
      <p style="color:#64748b">Read-only branch-scoped overview. Operational links use existing controlled workflows; this page never posts stock, receives goods or changes purchase orders.</p>
    </div>
    @php($cards = [
      ['title'=>'Purchase orders','n'=>$orders,'note'=>'Draft: '.($draftOrders ?? 'n/a').' · Submitted: '.($submittedOrders ?? 'n/a')],
      ['title'=>'Suppliers with orders','n'=>$suppliers,'note'=>'Suppliers with orders in accessible branches'],
      ['title'=>'Goods receipt records','n'=>$receipts,'note'=>'Receiving history; not necessarily complete orders'],
      ['title'=>'Supplier returns','n'=>$rma,'note'=>'Requested/approved: '.($rmaOpen ?? 'n/a')],
      ['title'=>'Stock count drafts','n'=>$countDrafts,'note'=>'Require review before posting'],
      ['title'=>'Transfers in transit','n'=>$transfersTransit,'note'=>'Only transfers between accessible branches'],
      ['title'=>'Low-stock thresholds hit','n'=>$lowStock,'note'=>'Thresholds with on-hand at/below minimum'],
      ['title'=>'Negative stock rows','n'=>$negativeStock,'note'=>'Investigate if nonzero; no automatic correction'],
    ])
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;margin-bottom:20px">
      @foreach($cards as $card)
      <div style="background:#fff;border:1px solid #dce7f4;border-radius:14px;padding:20px">
        <div style="font-size:14px;font-weight:700;color:#243e5d">{{ $card['title'] }}</div>
        <div style="font-size:32px;font-weight:800;color:#0f2d4d;padding:8px 0">{{ $card['n'] === null ? 'N/A' : $card['n'] }}</div>
        <div style="font-size:12px;color:#64748b">{{ $card['note'] }}</div>
      </div>
      @endforeach
    </div>
    @if(($negativeStock ?? 0)>0)
      <div style="padding:14px 18px;border-radius:12px;background:#fff0ed;border:1px solid #fecaca;margin-bottom:18px;color:#8e231c">Negative stock detected in accessible branches. Review Inventory before posting further adjustments.</div>
    @endif
    <div style="background:#fff;border:1px solid #dce7f4;border-radius:14px;padding:20px">
      <h2 style="font-size:20px;margin:0 0 14px;color:#0f2d4d">Open existing workflows</h2>
      @foreach($links as $link)
        @if(\Illuminate\Support\Facades\Route::has($link['name']))
          <div style="display:flex;justify-content:space-between;align-items:center;gap:16px;border-top:1px solid #eef2f7;padding:16px 0;flex-wrap:wrap">
            <div><strong>{{ $link['label'] }}</strong><div style="color:#64748b;font-size:13px;margin-top:3px">{{ $link['detail'] }}</div></div>
            <a href="{{ route($link['name']) }}" style="background:#2583eb;color:#fff;text-decoration:none;padding:10px 15px;border-radius:8px;font-weight:700">Open module</a>
          </div>
        @endif
      @endforeach
    </div>
    <p style="font-size:12px;color:#64748b;margin:16px 0">N/A means that a source table is unavailable. Counts are not a reconciliation certificate; posting and access controls require independent QA.</p>
</div>
@endsection
