{{-- Labels that print by themselves when something new is added. The page is loaded in a hidden frame, so nothing opens and no pop-up is blocked. --}}
@php $pr = \App\Services\Phones\PhoneRules::shop((int) auth()->user()->ra_shop_id); $first = session('print_units') ? ['units', session('print_units')] : (session('print_repairs') ? ['repairs', session('print_repairs')] : null); $ids = $first ? implode(',', (array) $first[1]) : ''; @endphp
@if($pr['labels'] === 'yes')
<iframe name="ph-print" id="ph-print" title="Labels" hidden style="display:none"></iframe>
@foreach(['units' => 'ra.phones.labels', 'repairs' => 'ra.phones.repairs.labels'] as $k => $to)<form method="post" action="{{ route($to) }}" target="ph-print" id="ph-print-{{ $k }}" hidden>@csrf<input type="hidden" name="{{ $k }}"><input type="hidden" name="copies" value="1"><input type="hidden" name="layout" value="{{ $pr['label_size'] }}"><input type="hidden" name="price" value="1"></form>@endforeach
<script>window.raPrintLabels=function(kind,ids){var f=document.getElementById('ph-print-'+kind),w=document.getElementById('ph-print');if(!f||!ids||innerWidth<701)return;f.elements[kind].value=ids;w.onload=function(){w.onload=null;try{if(w.contentDocument.querySelector('.sheet'))w.contentWindow.print()}catch(e){}};f.submit()};
@if($first)addEventListener('load',function(){raPrintLabels(@json($first[0]),@json($ids))});@endif</script>
@endif
