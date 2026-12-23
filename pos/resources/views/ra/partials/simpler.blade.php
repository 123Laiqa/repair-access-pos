{{-- Simpler screens: darker action colour and helper text (4.5:1 or better), bigger targets, one small pager. A shop's own colours still win. --}}
<style>
:root{--brand:#1561ba;--muted:#526981}
.btn,button.btn{min-height:44px}.btn.small,button.btn.small{min-height:36px}.btn:hover{background:#0f4f99}.btn.soft,button.soft{color:#125196}.btn.soft:hover{background:#dcebfd}.btn.light:hover{background:#eef4fb}
label{font-size:13px;color:#3d556c}.field-help,.tiny,.table-sub{font-size:12.5px;color:#4f657b}
.stat .label,.nav-label,th{color:#526981}input::placeholder,textarea::placeholder{color:#64788d}input,select,textarea{border-color:#8093a7;min-height:44px}input[type=checkbox],input[type=radio]{min-height:0}
button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,summary:focus-visible,[tabindex]:focus-visible{outline:3px solid #1561ba;outline-offset:2px}
body .stat .hint,body .hint,body .retail-intro{color:#4f657b!important}.pg .pg-bar button{background:#1561ba}#ra-returns-page a[href*="void"]{background:#1561ba!important}.rb-setup-notice a{color:#125196!important}.pill.approved,.pill.active{color:#17683d}#ra-returns-page button[type=submit],#ra-returns-page .r17-form>button{background-color:#1561ba}#ra-returns-page button.soft{background:#edf5ff}.rb-setup-notice a,#ra-returns-page a:not(.btn){color:#125196}
[id]{scroll-margin-top:92px}
body .retail-nav a[aria-current="page"],body .ra-sec a.on{background:#1561ba;border-color:#1561ba}.retail-stat span,.retail-muted,.retail-intro,.ck-empty{color:#4f657b}
.pagination{margin:12px 0 0}
.ra-pager{display:flex;align-items:center;justify-content:space-between;gap:6px 14px;flex-wrap:wrap;min-height:44px;margin-top:10px;font-size:14px}
.ra-pager p{margin:0;color:#4f657b}.ra-pager div{display:flex;align-items:center;gap:4px}
.ra-pager a,.ra-pager div>span{display:inline-flex;align-items:center;justify-content:center;min-width:44px;height:44px;padding:0 10px;border-radius:9px;font-weight:700}
.ra-pager a{color:#125196}.ra-pager a:hover{background:#e8f1fc}.ra-pager [aria-current]{background:#1561ba;color:#fff}.ra-pager [aria-disabled]{color:#5d7186;font-weight:600}.ra-pager .gap{min-width:18px;padding:0}
@media(max-width:480px){.ra-pager div{width:100%;justify-content:space-between}.ra-pager a.n,.ra-pager .gap{display:none}}
.sx-more{position:relative}.sx-more>summary{list-style:none;cursor:pointer}.sx-more>summary::-webkit-details-marker{display:none}
.sx-more>div{position:absolute;right:0;top:calc(100% + 6px);z-index:30;display:grid;gap:2px;min-width:220px;max-width:90vw;padding:8px;background:#fff;border:1px solid var(--stroke);border-radius:12px;box-shadow:0 12px 30px #10264126}
.sx-more>div a{padding:11px 12px;border-radius:8px;color:#122c49;font-weight:650}.sx-more>div a:hover{background:#eef4fb}
@media(max-width:610px){.card table.table{display:block;overflow-x:auto;min-width:0}td.empty[colspan]{text-align:left}.sx-more>div{left:0;right:auto}}
</style>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 let box=null;try{box=sessionStorage;box.length;}catch(e){box=null;}
 // After changing page in a list, start at the top of that list, not the top of the screen.
 const pagers=[...document.querySelectorAll('[data-ra-pager]')];
 pagers.forEach((p,i)=>p.addEventListener('click',e=>{if(e.target.closest('a'))box?.setItem('ra-pager',location.pathname+'|'+i);}));
 const [path,at]=(box?.getItem('ra-pager')||'').split('|');box?.removeItem('ra-pager');
 if(path===location.pathname&&pagers[at]){const list=pagers[at].closest('.card')||pagers[at].parentElement,head=list.querySelector('h1,h2')||list;head.tabIndex=-1;head.focus({preventScroll:true});head.scrollIntoView({block:'start'});}
 // Going back to Repairs keeps the search, stage and view you had.
 if(location.pathname==='/pos/repairs')box?.setItem('ra-repairs',location.search);
 const was=box?.getItem('ra-repairs')||'';
 if(was&&location.pathname!=='/pos/repairs')document.querySelectorAll('a[data-ra-back],a[data-back-repairs]').forEach(a=>{if(a.pathname==='/pos/repairs')a.search=was;});
 // A link to a part of a page puts the keyboard there too.
 const go=()=>{const t=location.hash.length>1&&document.getElementById(decodeURIComponent(location.hash.slice(1)));if(t&&t.hasAttribute('tabindex'))t.focus({preventScroll:true});};
 addEventListener('hashchange',go);go();
 document.addEventListener('click',e=>document.querySelectorAll('.sx-more[open]').forEach(d=>{if(!d.contains(e.target))d.open=false;}));
 document.addEventListener('keydown',e=>{const d=e.key==='Escape'&&document.querySelector('.sx-more[open]');if(d){d.open=false;d.querySelector('summary').focus();}});
});
</script>
