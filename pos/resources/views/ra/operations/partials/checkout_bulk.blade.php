{{-- Shared by both checkout layouts (checkout and checkout_simple), so there is one copy of these rules. --}}
@unless($exchangeContext ?? null)
<details class="panel" style="padding:16px;margin:12px 0" id="ra-bulk-imei"><summary><strong>Paste or scan several IMEIs</strong></summary>
<div class="field" style="margin-top:12px"><label for="ra-bulk-serials">IMEIs or serials (one per line, up to 50)</label><textarea id="ra-bulk-serials" data-camera-scan rows="5" maxlength="8000" autocomplete="off" spellcheck="false" placeholder="Scan each device, or paste a list" aria-describedby="ra-bulk-help ra-bulk-status"></textarea></div>
<p class="field-help" id="ra-bulk-help">Each IMEI is checked against the selected branch. Nothing is held until the sale is completed.</p>
<div class="quick"><button class="btn soft small" type="button" id="ra-bulk-check">Check IMEIs</button><button class="btn small" type="button" id="ra-bulk-add" hidden>Add ready devices</button><button class="btn light small" type="button" id="ra-bulk-clear">Clear list</button></div>
<p class="tiny" id="ra-bulk-status" role="status" aria-live="polite"></p>
<div class="table-wrap" id="ra-bulk-results-wrap" hidden><table style="width:100%;min-width:0;table-layout:fixed"><thead><tr><th style="width:32%">IMEI / serial</th><th style="width:30%">Product</th><th>Result</th></tr></thead><tbody id="ra-bulk-results"></tbody></table></div>
</details>
<details class="panel" style="padding:16px;margin:12px 0" id="ra-bulk-lines"><summary><strong>Paste a list: SKU and quantity, or IMEIs</strong></summary>
<div class="field" style="margin-top:12px"><label for="ra-bulk-lines-text">One row per line (up to 300)</label><textarea id="ra-bulk-lines-text" rows="6" maxlength="20000" autocomplete="off" spellcheck="false" placeholder="SCR-IP13, 10&#10;CASE-01, 25&#10;356000000000011" aria-describedby="ra-bulk-lines-help ra-bulk-lines-status"></textarea></div>
<p class="field-help" id="ra-bulk-lines-help">Parts and accessories: SKU and quantity. Devices: one row per device, with the IMEI (on its own, or after the SKU). You see the list, prices and quantities before anything is added. Stock is checked again when you complete the sale.</p>
<div class="quick"><button class="btn soft small" type="button" id="ra-bulk-lines-check">Check list</button><button class="btn small" type="button" id="ra-bulk-lines-add" hidden>Add ready rows</button><button class="btn light small" type="button" id="ra-bulk-lines-clear">Clear list</button></div>
<p class="tiny" id="ra-bulk-lines-status" role="status" aria-live="polite"></p>
<div class="table-wrap" id="ra-bulk-lines-wrap" hidden><table style="width:100%;min-width:0"><thead><tr><th>Row</th><th>Product</th><th>Qty</th><th>Price</th><th>Line</th><th>Result</th></tr></thead><tbody id="ra-bulk-lines-results"></tbody></table></div>
</details>
@endunless
@if(request()->boolean('bulk') && !($exchangeContext ?? null))
{{-- "Bulk sale" on Overview opens the paste-a-list box straight away. --}}
<script>window.addEventListener('load',()=>{const d=document.getElementById('ra-bulk-lines');d.open=true;d.parentElement.closest('details')?.setAttribute('open','');d.scrollIntoView({block:'center'});document.getElementById('ra-bulk-lines-text').focus({preventScroll:true});});</script>
@endif
