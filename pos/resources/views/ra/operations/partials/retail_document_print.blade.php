<p class="tiny print-hide">For 80mm receipts, select your 80mm printer and paper size in the print dialog. Use 100% scale and turn off browser headers and footers.</p>
<style>
.ra-document-identity {display:grid;grid-template-columns:1fr 1fr;gap:22px;margin:18px 0}
.ra-document-identity p {white-space:pre-line;overflow-wrap:anywhere}
.ra-document-totals {max-width:360px;margin:20px 0 0 auto}
.ra-document-totals p {display:flow-root;margin:8px 0}
.ra-document-totals b {float:right;margin-left:15px}
@media(max-width:620px){.ra-document-identity{grid-template-columns:1fr;gap:4px}}
@media print {
 .sidebar,.topbar,.print-hide,.nav-bottom,dialog {display:none!important}
 html,body {background:#fff!important;height:auto!important;min-height:0!important;overflow:visible!important}
 .app,.work,.page {display:block!important;width:100%!important;height:auto!important;min-height:0!important;max-height:none!important;overflow:visible!important;padding:0!important;margin:0!important}
 .ra-sale-receipt {border:0!important;box-shadow:none!important;border-radius:0!important;margin:0 auto!important;max-width:none!important;padding:0!important}
 .ra-sale-receipt .table-wrap {width:100%!important;overflow:visible!important}
 .ra-sale-receipt table {width:100%!important;min-width:0!important;table-layout:fixed!important}
 .ra-sale-receipt th,.ra-sale-receipt td {padding:7px 5px!important;overflow-wrap:anywhere!important;word-break:normal!important}
 .ra-sale-receipt th:first-child {width:46%}
 .ra-sale-receipt .tiny {overflow-wrap:anywhere}
 .ra-sale-receipt tr {break-inside:avoid}
 .ra-document-identity {grid-template-columns:1fr 1fr;gap:12px}
 html.ra-print-a4 .ra-sale-receipt {width:100%!important;font-size:11pt}
 html.ra-print-80 .ra-sale-receipt {width:72mm!important;max-width:72mm!important;min-width:0!important;margin:0!important;padding:0!important;box-sizing:border-box!important;font-size:10px!important}
 html.ra-print-80 .ra-document-identity {display:block!important}
 html.ra-print-80 .ra-document-totals {width:100%!important;max-width:100%!important;margin:10px 0 0!important;box-sizing:border-box!important;overflow-wrap:anywhere!important}
 html.ra-print-80 .ra-document-totals p {margin:5px 0!important}
 html.ra-print-80 .ra-sale-receipt h1 {font-size:16px!important}
 html.ra-print-80 .ra-sale-receipt h2 {font-size:13px!important}
 html.ra-print-80 .ra-sale-receipt p {overflow-wrap:anywhere}
 html.ra-print-80 .ra-sale-receipt table,html.ra-print-80 .ra-sale-receipt tbody,html.ra-print-80 .ra-sale-receipt tr,html.ra-print-80 .ra-sale-receipt td {display:block!important;width:100%!important}
 html.ra-print-80 .ra-sale-receipt thead {display:none!important}
 html.ra-print-80 .ra-sale-receipt tr {border-bottom:1px dashed #999;padding:5px 0}
 html.ra-print-80 .ra-sale-receipt td {border:0!important;padding:2px 0!important}
 html.ra-print-80 .ra-sale-receipt td[data-label]::before {content:attr(data-label) ": ";font-weight:bold}
 html.ra-print-80 .ra-sale-receipt .tiny {font-size:9px!important}
}
</style>
<script>
function raPrepareReceipt(format) {
 const root=document.documentElement;
 root.classList.remove('ra-print-a4','ra-print-80');
 root.classList.add(format==='80'?'ra-print-80':'ra-print-a4');
 let page=document.getElementById('ra-print-page-size');
 if(!page){page=document.createElement('style');page.id='ra-print-page-size';document.head.appendChild(page);}
 // Roll length and paper width are selected in the printer driver. CSS cannot
 // combine a fixed width with an automatic height in the @page size property.
 page.textContent=format==='80'?'@page { size:auto; margin:4mm; }':'@page { size:A4 portrait; margin:12mm; }';
}
function raPrintReceipt(format) {
 raPrepareReceipt(format);
 window.print();
}
</script>
