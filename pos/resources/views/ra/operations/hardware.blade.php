@extends('ra.layout')
@section('title', 'Hardware & Printing')
@section('content')
<style>
.ra-hw-wrap{max-width:1120px;margin:auto;padding:20px}.ra-hw-card{background:#fff;border:1px solid #dae5f2;border-radius:16px;padding:22px;margin:18px 0}.ra-hw-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:16px}.ra-hw-wrap input,.ra-hw-wrap select{padding:12px;border:1px solid #c9d8eb;border-radius:8px;width:100%;box-sizing:border-box}.ra-hw-wrap button,.ra-hw-wrap .ra-hw-action{display:inline-block;background:#237bea;color:white;padding:11px 18px;border:0;border-radius:9px;cursor:pointer;text-decoration:none;margin-top:12px}.ra-hw-note{color:#4e637d}.ra-hw-table{width:100%;border-collapse:collapse}.ra-hw-table th,.ra-hw-table td{padding:10px;border-bottom:1px solid #e8eef5;text-align:left}.ra-hw-labels{display:grid;grid-template-columns:repeat(auto-fill, minmax(215px,1fr));gap:8px}.ra-hw-label{border:1px dashed #a1a1a1;text-align:center;padding:12px;background:white;color:black;break-inside:avoid;min-height:95px}.ra-hw-label svg{max-width:100%;height:44px}.ra-hw-label .sku{font-size:12px;font-weight:bold}.ra-hw-label .name{font-size:13px}.ra-hw-print-only{display:none}
.ra-hw-label{min-width:0}.ra-hw-label .name,.ra-hw-label .sku{overflow-wrap:anywhere}
.ra-hw-wrap{width:100%;box-sizing:border-box}.ra-hw-card,.ra-hw-grid>*{min-width:0}.ra-hw-wrap textarea{padding:12px;border:1px solid #c9d8eb;border-radius:8px;width:100%;box-sizing:border-box;resize:vertical}.ra-hw-wrap p,.ra-hw-wrap h1,.ra-hw-wrap h2,.ra-hw-wrap summary{overflow-wrap:anywhere}.ra-hw-table-wrap{overflow:auto;max-width:100%}.ra-hw-table-wrap table{min-width:620px}.ra-hw-table td{overflow-wrap:anywhere}.ra-hw-check-confirm{display:block;margin-top:16px}.ra-hw-check-confirm input{width:auto;margin-right:6px}.ra-hw-check-status{font-weight:700}.ra-hw-check-history{margin-top:20px}.ra-hw-check-history summary{cursor:pointer;font-weight:700}.ra-hw-check-history dl{display:grid;grid-template-columns:140px minmax(0,1fr);gap:6px 12px}.ra-hw-check-history dd{margin:0;overflow-wrap:anywhere;white-space:pre-wrap}.ra-hw-check-history article{padding:14px 0;border-bottom:1px solid #e8eef5}.ra-hw-wrap nav{margin-top:14px}
@media(max-width:480px){.ra-hw-wrap{padding:10px}.ra-hw-card{padding:16px}.ra-hw-grid{grid-template-columns:minmax(0,1fr)}.ra-hw-check-history dl{grid-template-columns:minmax(0,1fr);gap:2px}.ra-hw-check-history dd{margin-bottom:6px}}
@media print{
 .sidebar,.topbar,dialog,.ra-hw-no-print{display:none!important}
 html,body{background:#fff!important;height:auto!important;min-height:0!important;overflow:visible!important}
 .app,.work,.page{display:block!important;width:100%!important;height:auto!important;min-height:0!important;overflow:visible!important;padding:0!important;margin:0!important}
 .page>:not(.ra-hw-wrap){display:none!important}
 .ra-hw-wrap{max-width:none;padding:0;margin:0}.ra-hw-card{border:0;padding:0;break-inside:avoid}
 html:not([data-ra-hw-print="labels"]) #ra-hw-label-print{display:none!important}
 html[data-ra-hw-print="labels"] .ra-hw-wrap>*{display:none!important}
 html[data-ra-hw-print="labels"] #ra-hw-label-card{display:block!important;margin:0}
 html[data-ra-hw-print="labels"] #ra-hw-label-card>*{display:none!important}
 html[data-ra-hw-print="labels"] #ra-hw-label-card>#ra-hw-label-print{display:block!important;width:100%;padding:0;margin:0}
 .ra-hw-label{border:1px solid #bbb;page-break-inside:avoid}
 @page{margin:8mm}
}
</style>
<div class="ra-hw-wrap">
<h1>Hardware & Printing</h1><p class="ra-hw-note">Look up products with a scanner that types into a field, then prepare product labels or open a receipt to print.</p>
@if(session('message'))<div class="notice ra-hw-no-print" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error ra-hw-no-print ra-hw-form-error" role="alert">{{ $errors->first() }}</div>@endif
<div class="ra-hw-card"><h2>Scan a product</h2><p class="ra-hw-note">Click the barcode or SKU field and scan. Press Enter to find an exact match in the selected branch. The lookup leaves sales and stock unchanged.</p>
<form method="GET" action="{{ route('ra.hardware') }}" id="scanForm" class="ra-hw-no-print"><div class="ra-hw-grid"><label>Branch<select name="branch" required>@foreach($branches as $branch)
<option value="{{ $branch->id }}" @selected($branchId == $branch->id)>{{ $branch->name }}</option>
@endforeach
</select></label><label>Barcode / SKU<input id="ra-hw-scan" name="scan" value="{{ $term }}" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="128" placeholder="Click here, then scan" @disabled(!$branchId)></label></div><button type="submit" @disabled(!$branchId)>Find product</button></form>
@if(!$branchId)<p class="ra-hw-note">No active branch is assigned to you. Ask the shop owner to assign a branch before testing or recording hardware checks.</p>@endif
@if($term !== '')
    @if($scanAmbiguous)
        <p class="notice error ra-hw-no-print" role="alert">More than one product uses this code in this branch. Check the SKU or ask a manager to correct the duplicated code.</p>
    @elseif($match)
        <p class="ra-hw-no-print"><strong>Match:</strong> {{ $match->name }} — SKU {{ $match->sku }} — Recorded stock balance {{ $match->quantity }}</p>
    @else
        <p class="ra-hw-no-print">No matching barcode or SKU in this permitted branch.</p>
    @endif
@endif
</div>
<div class="ra-hw-card"><h2>Receipt printing</h2><p class="ra-hw-note">Open an existing sale receipt from Checkout → Recent sales, then choose Print A4 or Print 80mm. Select the installed printer and matching paper size in the print dialog. The POS does not control or verify cash-drawer opening. Your installed printer driver may open a connected drawer when printing, including samples and reprints.</p>
@if($branchId)<div class="ra-hw-no-print"><a class="ra-hw-action" href="{{ route('ra.hardware.sample',['branch'=>$branchId,'paper'=>'a4']) }}">Preview A4 sample</a> <a class="ra-hw-action" href="{{ route('ra.hardware.sample',['branch'=>$branchId,'paper'=>'80']) }}">Preview 80mm sample</a></div><p class="ra-hw-note">Sample previews create no sale or payment. Record a result below only after checking the actual printout.</p>@endif
<button type="button" class="ra-hw-no-print" onclick="raPrintHardware('instructions')">Print this instruction sheet</button></div>
<div class="ra-hw-card" id="ra-hw-label-card"><h2>Product labels</h2><p class="ra-hw-note">Pick a product to prepare labels for its exact SKU using Code 39. Scanners must support Code 39. Lowercase or unsupported characters are rejected rather than changed. Review the labels, then choose Print labels and select your installed printer. Scan a barcode or SKU above to select a product outside the initial list.</p>
@if($products->isEmpty())
    <p class="ra-hw-no-print">No stock products available for this branch.</p>
@else
<label class="ra-hw-no-print">Product<select id="ra-hw-product">@foreach($products as $product)
<option value="{{ $product->id }}" data-name="{{ $product->name }}" data-sku="{{ $product->sku }}" @selected($match && $match->id == $product->id)>{{ $product->name }} ({{ $product->sku }})</option>
@endforeach
</select></label>
<label class="ra-hw-no-print">Labels to print<input id="ra-hw-count" type="number" value="1" min="1" max="24"></label><button type="button" class="ra-hw-no-print" id="ra-hw-build">Prepare labels</button><button type="button" class="ra-hw-no-print" id="ra-hw-print" style="display:none" onclick="raPrintHardware('labels')">Print labels</button>
<div class="ra-hw-print-target ra-hw-print-only" id="ra-hw-label-print"><div id="ra-hw-label-list" class="ra-hw-labels"></div></div>
@endif
</div>
<div class="ra-hw-card"><h2>Cash drawer & device compatibility</h2><p class="ra-hw-note">Automatic cash-drawer control is not implemented. The POS sends no drawer-opening command, and recording a check below does not operate a device. A printer driver may open a connected drawer during printing, so check its settings and follow the actual device manufacturer's supported setup instructions. No printer, scanner, drawer model or connection is assumed by the POS.</p></div>
@if($branchId)
<div class="ra-hw-card ra-hw-no-print" id="hardware-checks"><h2>Recorded device checks · {{ $branches->firstWhere('id',$branchId)?->name }}</h2>
<p class="ra-hw-note">These are operator-attested results for the model and connection entered. The POS cannot verify physical printing, scanning or drawer operation. A blank result means no check has been recorded; it does not mean the device passed. Retest after changing the device, driver or connection.</p>
<div class="ra-hw-table-wrap"><table class="ra-hw-table"><thead><tr><th>Check</th><th>Latest recorded result</th><th>Device / connection</th><th>Recorded at</th></tr></thead><tbody>
@foreach($checkTypes as $type=>$label)
@php($latest=$latestChecks->get($type))
<tr><td>{{ $label }}</td><td class="ra-hw-check-status">{{ $latest ? ($latest->result === 'passed' ? 'Operator reported pass' : 'Operator reported fail') : 'Not recorded' }}</td><td>@if($latest){{ $latest->device_model }}<br><span class="ra-hw-note">{{ $latest->connection }}</span>@else—@endif</td><td>{{ $latest?->created_at ?: '—' }}</td></tr>
@endforeach
</tbody></table></div>
@if($canRecordChecks)
<details class="ra-hw-check-history" @if($errors->any()) open @endif><summary>Record a check you performed</summary>
<p>Enter the actual device and connection, then describe what you tested. Keep credentials and access codes out of this record. Saved checks remain in the history; record a new result after a retest.</p>
<form method="POST" action="{{ route('ra.hardware.checks.store') }}">@csrf
<input type="hidden" name="branch_id" value="{{ $branchId }}"><input type="hidden" name="check_key" value="{{ old('check_key',$checkKey) }}">
<div class="ra-hw-grid"><label>Check performed<select name="check_type" required><option value="">Select the check you performed</option>@foreach($checkTypes as $type=>$label)<option value="{{ $type }}" @selected(old('check_type')===$type)>{{ $label }}</option>@endforeach</select></label>
<label>Result<select name="result" required><option value="">Select the observed result</option><option value="passed" @selected(old('result')==='passed')>Passed in my test</option><option value="failed" @selected(old('result')==='failed')>Failed in my test</option></select></label>
<label>Actual manufacturer and model<input name="device_model" value="{{ old('device_model') }}" minlength="2" maxlength="160" required placeholder="Read the model from the device"></label>
<label>Actual connection / setup<input name="connection" value="{{ old('connection') }}" minlength="2" maxlength="160" required placeholder="Describe how this device is connected"></label></div>
<label style="display:block;margin-top:14px">What did you test and observe?<textarea name="details" minlength="10" maxlength="1000" rows="3" required>{{ old('details') }}</textarea></label>
<label class="ra-hw-check-confirm"><input type="checkbox" name="confirm_performed" value="1" required> I performed this check on the stated device and branch. This is my recorded observation, not automatic hardware verification.</label>
<button type="submit">Save my check result</button></form></details>
@else<p class="ra-hw-note">A shop owner or assigned manager can record a physical check after performing it.</p>@endif
@if($checks->total())<details class="ra-hw-check-history" @if(request()->filled('checks_page')) open @endif><summary>Check history ({{ $checks->total() }} records)</summary>
@foreach($checks as $check)<article><strong>{{ $checkTypes[$check->check_type] ?? 'Recorded device check' }} · Operator reported {{ $check->result === 'passed' ? 'pass' : 'fail' }}</strong><dl><dt>Device / connection</dt><dd>{{ $check->device_model }} · {{ $check->connection }}</dd><dt>Observed result</dt><dd>{{ $check->details }}</dd><dt>Recorded by</dt><dd>Staff #{{ $check->created_by ?: 'unavailable' }} · {{ $check->created_at }} · Check #{{ $check->id }}</dd></dl></article>@endforeach
{{ $checks->fragment('hardware-checks')->links() }}</details>@endif
</div>
@endif
</div>
<script>
(function(){
 window.raPrintHardware=function(mode){
  if(mode==='labels'&&!document.querySelector('#ra-hw-label-list .ra-hw-label'))return;
  document.documentElement.dataset.raHwPrint=mode==='labels'?'labels':'instructions';
  window.print();
 };
 window.addEventListener('afterprint',function(){delete document.documentElement.dataset.raHwPrint;});
 const scanInput=document.getElementById('ra-hw-scan');
 if(scanInput&&!scanInput.disabled&&window.location.hash!=='#hardware-checks'&&!document.querySelector('.ra-hw-form-error')){scanInput.focus();if(scanInput.value)scanInput.select();}
 if(scanInput)scanInput.addEventListener('focus',function(){if(this.value)this.select();});
 const selector=document.getElementById('ra-hw-product'); if(!selector)return;
 // Code 39 barcodes, with an explicit stop/start character and narrow/wide units.
 const chars='0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-. $/+%*';
 const patterns=['nnnwwnwnn','wnnwnnnnw','nnwwnnnnw','wnwwnnnnn','nnnwwnnnw','wnnwwnnnn','nnwwwnnnn','nnnwnnwnw','wnnwnnwnn','nnwwnnwnn','wnnnnwnnw','nnwnnwnnw','wnwnnwnnn','nnnnwwnnw','wnnnwwnnn','nnwnwwnnn','nnnnnwwnw','wnnnnwwnn','nnwnnwwnn','nnnnwwwnn','wnnnnnnww','nnwnnnnww','wnwnnnnwn','nnnnwnnww','wnnnwnnwn','nnwnwnnwn','nnnnnnwww','wnnnnnwwn','nnwnnnwwn','nnnnwnwwn','wwnnnnnnw','nwwnnnnnw','wwwnnnnnn','nwnnwnnnw','wwnnwnnnn','nwwnwnnnn','nwnnnnwnw','nwnnwnwnn','nwnwnwnnn','nnnwnwnwn','nwnwnnnwn','nwnnnwnwn','nnnwnwwnn','nwwnnnwnn'];
 const lookup={};for(let i=0;i<chars.length;i++)lookup[chars[i]]=patterns[i];
 function svgBarcode(code){if(!/^[0-9A-Z.\- $/+%]+$/.test(code))return null;let units=[],value='*'+code+'*';for(let c of value){let p=lookup[c];if(!p)return null;for(let i=0;i<p.length;i++){units.push([i%2===0,p[i]==='w'?3:1]);}units.push([false,1]);}
 let x=0,s='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ';const width=units.reduce((n,v)=>n+v[1],0);s+=width+' 50" role="img" aria-label="Barcode">';for(const v of units){if(v[0])s+='<rect x="'+x+'" y="0" width="'+v[1]+'" height="50" fill="black"/>';x+=v[1];}return s+'</svg>';}
 const area=document.getElementById('ra-hw-label-list'),count=document.getElementById('ra-hw-count');
 function clearLabels(){area.textContent='';document.getElementById('ra-hw-label-print').style.display='none';document.getElementById('ra-hw-print').style.display='none';}
 selector.addEventListener('change',clearLabels);count.addEventListener('input',clearLabels);
 document.getElementById('ra-hw-build').addEventListener('click',function(){let opt=selector.selectedOptions[0],sku=opt.dataset.sku||'',name=opt.dataset.name||'',qty=Math.max(1,Math.min(24,parseInt(count.value,10)||1));clearLabels();let barcode=svgBarcode(sku);if(!barcode){alert('This exact SKU contains characters unsupported by Code 39, including lowercase letters. No characters have been changed and no label was created. Ask a manager to review the product code.');return;}for(let i=0;i<qty;i++){let el=document.createElement('div');el.className='ra-hw-label';let n=document.createElement('div');n.className='name';n.textContent=name;let b=document.createElement('div');b.innerHTML=barcode;let sc=document.createElement('div');sc.className='sku';sc.textContent=sku;el.append(n,b,sc);area.appendChild(el);}document.getElementById('ra-hw-label-print').style.display='block';document.getElementById('ra-hw-print').style.display='inline-block';});
})();
</script>
@endsection
