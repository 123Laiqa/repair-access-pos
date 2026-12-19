{{-- Owner, 19 Dec call: editable grid cells, "fill selected rows" for bulk changes, Save, and a full-screen button.
     Cells: <input class="pg-cell pe" data-row="…" data-col="…" data-orig="…" value="…">. Rows with a .pe-pick checkbox can be
     filled in bulk. $saveUrl receives {changes:[{row,col,value,orig}]} and answers {saved:[…],errors:[{row,col,message}]}. --}}
<style>
.pe-tools{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 10px}
.pg .pe-tools button,.pg .pe-tools select,.pg .pe-tools input{width:auto;min-width:0;max-width:260px;display:inline-block;margin:0;height:auto;font:inherit;font-size:13px;padding:7px 10px;border-radius:8px;border:1px solid var(--line,#e5e7eb);background:#fff;color:#111827}
.pg .pk input,.pg input.pe-pick{width:16px;height:16px;min-width:0;margin:0;padding:0;display:inline-block}
.pg .pe-tools .pe-save{background:var(--o,#f97316);color:#fff;border-color:transparent;font-weight:700}
.pe-tools .pe-save:disabled{opacity:.5}
.pg .pe.chg{background:#fef9c3}.pg .pe.saved{background:#dcfce7}.pg .pe.bad{background:#fee2e2}
.pg .pe[readonly]{color:#9ca3af;cursor:not-allowed}
.pg td.pk{text-align:center;padding:0 6px}
.pg.pg-max{position:fixed;inset:0;z-index:1000;background:#fff;padding:14px;overflow:auto;margin:0}
.pg.pg-max .pg-wrap{max-height:calc(100vh - 170px)}
</style>
<div class="pe-tools" data-pe-tools data-save-url="{{ $saveUrl }}">
<button type="button" class="pe-save" data-pe-save disabled>Save changes</button>
<span class="pg-note" data-pe-count style="margin:0">No changes yet</span>
<span style="margin-left:12px" class="pg-note">Selected rows:</span>
<select data-pe-col aria-label="Column to fill">@foreach($fillable as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
<input data-pe-val aria-label="Value to fill" placeholder="New value" size="10">
<button type="button" data-pe-fill>Fill selected rows</button>
<button type="button" data-pe-undo>Undo unsaved</button>
<button type="button" data-pe-max style="margin-left:auto" aria-pressed="false">⤢ Full screen</button>
</div>
<script>
(function(){
var tools=document.querySelector('[data-pe-tools]'),pg=tools.closest('.pg'),url=tools.dataset.saveUrl,
    tok=document.querySelector('meta[name=csrf-token]')?.content||'{{ csrf_token() }}',
    save=tools.querySelector('[data-pe-save]'),count=tools.querySelector('[data-pe-count]');
function cells(){return [].slice.call(pg.querySelectorAll('input.pe:not([readonly])'));}
function changed(){return cells().filter(function(i){return i.value!==i.dataset.orig;});}
function refresh(){var n=changed().length;cells().forEach(function(i){i.classList.toggle('chg',i.value!==i.dataset.orig);});
  save.disabled=!n;count.textContent=n?n+' unsaved change'+(n>1?'s':''):'No changes yet';}
pg.addEventListener('input',function(e){if(e.target.classList.contains('pe')){e.target.classList.remove('saved','bad');e.target.title='';refresh();}});
pg.addEventListener('change',function(e){if(e.target.matches('[data-pe-all]'))pg.querySelectorAll('.pe-pick').forEach(function(c){c.checked=e.target.checked;});});
tools.querySelector('[data-pe-fill]').addEventListener('click',function(){
  var col=tools.querySelector('[data-pe-col]').value,val=tools.querySelector('[data-pe-val]').value,n=0;
  pg.querySelectorAll('.pe-pick:checked').forEach(function(c){c.closest('tr').querySelectorAll('input.pe[data-col="'+col+'"]:not([readonly])').forEach(function(i){i.value=val;n++;});});
  refresh();if(!n)alert('Tick the rows to change first (the box at the start of each row).');});
tools.querySelector('[data-pe-undo]').addEventListener('click',function(){cells().forEach(function(i){i.value=i.dataset.orig;i.classList.remove('bad');i.title='';});refresh();});
save.addEventListener('click',function(){
  var list=changed();if(!list.length)return;save.disabled=true;save.textContent='Saving…';
  fetch(url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':tok},credentials:'same-origin',
    body:JSON.stringify({changes:list.map(function(i){return {row:i.dataset.row,col:i.dataset.col,value:i.value,orig:i.dataset.orig};})})})
  .then(function(r){return r.json().then(function(j){return {ok:r.ok,j:j};});})
  .then(function(res){var bad={};(res.j.errors||[]).forEach(function(e){bad[e.row+'|'+e.col]=e.message;});
    if(!res.ok&&!res.j.errors){alert(res.j.message||'Not saved. Please try again.');}
    list.forEach(function(i){var k=i.dataset.row+'|'+i.dataset.col;
      if(bad[k]){i.classList.add('bad');i.title=bad[k];}else if(res.ok){i.dataset.orig=i.value;i.classList.add('saved');}});
    refresh();save.textContent='Save changes';
    count.textContent=(res.j.saved||[]).length+' saved'+(Object.keys(bad).length?', '+Object.keys(bad).length+' not saved (hover the red cells)':'');})
  .catch(function(){save.textContent='Save changes';refresh();alert('Not saved: the connection failed. Your changes are still on the page.');});
});
var mx=tools.querySelector('[data-pe-max]');
function setMax(on){pg.classList.toggle('pg-max',on);mx.setAttribute('aria-pressed',on);mx.textContent=on?'✕ Exit full screen':'⤢ Full screen';}
mx.addEventListener('click',function(){var on=!pg.classList.contains('pg-max');setMax(on);
  try{if(on&&pg.requestFullscreen)pg.requestFullscreen().catch(function(){});else if(!on&&document.fullscreenElement)document.exitFullscreen();}catch(e){}});
document.addEventListener('fullscreenchange',function(){if(!document.fullscreenElement&&pg.classList.contains('pg-max'))setMax(false);});
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&pg.classList.contains('pg-max'))setMax(false);});
window.addEventListener('beforeunload',function(e){if(changed().length){e.preventDefault();e.returnValue='';}});
})();
</script>
