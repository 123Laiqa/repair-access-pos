@extends('ra.layout')
@section('content')
<div style="max-width:1080px;margin:28px auto;padding:0 22px;color:#102f52">
 <div style="font-size:11px;color:#1674d5;font-weight:800;letter-spacing:.12em">W54 / WHOLESALE SUPPLIER</div>
 <h1 style="font-size:30px;margin:8px 0 12px">CSV Quantity Updates</h1>
 <p style="color:#537196">Preview up to 100 approved supplier SKUs, then explicitly confirm one atomic batch. These are <strong>supplier-reported catalogue quantities only</strong>, not physical warehouse stock, POS inventory, reservations, payments or VAT.</p>
 @if(session('success'))<p style="padding:14px;background:#e5f8ed;border:1px solid #a6e2c0;border-radius:9px;color:#146a43">{{session('success')}}</p>@endif
 @if(session('error'))<p style="padding:14px;background:#fff0ec;border:1px solid #f3bea8;border-radius:9px;color:#a63b20">{{session('error')}}</p>@endif
 @if($errors->any())<p style="padding:14px;background:#fff0ec;border-radius:9px;color:#a63b20">{{implode(' | ',$errors->all())}}</p>@endif
 <section style="background:#fff;border:1px solid #d4e1f2;border-radius:16px;padding:22px;margin-top:18px">
  <h2 style="font-size:19px;margin:0 0 12px">Step 1 — Preview CSV</h2>
  <p>Exact columns: <code>sku,expected_quantity,new_quantity</code>. One SKU per row, no commas inside SKUs. Expected quantity must match the current approved listing; all rows are rejected if one fails.</p>
  <form method="post" action="{{route('ra.wholesale.csv.preview')}}">@csrf
   <label for="csv_text" style="display:block;font-weight:700;margin-bottom:6px">CSV lines (paste from spreadsheet)</label>
   <textarea id="csv_text" name="csv_text" required rows="6" maxlength="24000" style="width:100%;padding:12px;border:1px solid #bdd0e8;border-radius:8px;font-family:monospace">{{old('csv_text',"sku,expected_quantity,new_quantity\nIP16P-256-BLK-A,5,6")}}</textarea>
   <label for="reason" style="display:block;font-weight:700;margin:12px 0 6px">Reason (8–220 characters)</label>
   <input id="reason" name="reason" required minlength="8" maxlength="220" value="{{old('reason','Supplier CSV stock count update')}}" style="width:100%;padding:12px;border:1px solid #bdd0e8;border-radius:8px">
   <button type="submit" style="margin-top:14px;background:#267fe8;border:0;border-radius:8px;color:#fff;padding:12px 18px;cursor:pointer;font-weight:700">Validate and preview — no changes yet</button>
  </form>
 </section>
 @if($preview && $token)
 <section style="background:#fff;border:1px solid #bad4f2;border-radius:16px;padding:22px;margin-top:18px">
  <h2 style="font-size:19px;margin:0 0 12px">Step 2 — Review {{count($preview)}} changes</h2>
  <p>Preview expires after 15 minutes. Quantities are rechecked when you confirm; stale or duplicated submissions make no changes.</p>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th align="left">SKU</th><th align="right">Current expected</th><th align="right">New reported</th></tr></thead><tbody>
  @foreach($preview as $item)<tr style="border-top:1px solid #dbe6f4"><td style="padding:10px 4px">{{$item['sku']}}</td><td align="right">{{$item['expected']}}</td><td align="right">{{$item['new']}}</td></tr>@endforeach
  </tbody></table></div>
  <form method="post" action="{{route('ra.wholesale.csv.confirm')}}">@csrf<input type="hidden" name="preview_token" value="{{$token}}"><button type="submit" style="margin-top:16px;background:#1464c2;color:white;border:0;padding:12px 18px;border-radius:8px;font-weight:700;cursor:pointer">Confirm entire batch &amp; save audit</button></form>
 </section>
 @endif
 <section style="background:#fff;border:1px solid #d4e1f2;border-radius:16px;padding:22px;margin-top:18px"><h2 style="font-size:19px;margin:0 0 12px">Recent accepted imports</h2>
 @forelse($batches as $batch)<div style="padding:10px 0;border-bottom:1px solid #e2eaf4">Batch #{{$batch->id}} · {{$batch->row_count}} SKU(s) · {{$batch->created_at}}<div style="color:#537196">{{$batch->reason}}</div></div>@empty <p>No confirmed CSV imports yet.</p>@endforelse
 <p style="color:#537196">Each SKU change is also visible in <a href="{{route('ra.wholesale.stock.supplier')}}">Supplier Stock Updates</a> and Superadmin's existing Quantity Change Audit.</p>
 </section>
</div>
@endsection
