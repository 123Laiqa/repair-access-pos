<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data:; form-action 'none'; base-uri 'none'">
<title>My Mobile App · Five design concepts</title>
<style>
*{box-sizing:border-box}
body{margin:0;font:16px/1.5 system-ui;background:#eff3f6;color:#182e48}
main{width:min(1080px,100%);margin:auto;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:36px;padding:28px}
h1{font-size:32px;letter-spacing:-1.3px;margin:0}
p{margin:6px 0 16px}
#design{background:white;border-radius:22px;padding:24px}
#stage{position:sticky;top:12px;align-self:start;min-width:0}
#stage>p{text-align:center}
#stage>button,.jump{display:block;min-height:46px;padding:12px;border:0;background:#173760;color:white;border-radius:12px;text-align:center;font:650 15px system-ui;cursor:pointer;width:100%;margin:14px auto;max-width:410px;text-decoration:none}
.jump{display:none}
#review-note{padding:16px;background:white;border-radius:16px}
@media(max-width:820px){main{display:flex;flex-direction:column;padding:10px;gap:18px}#stage{position:static;width:100%}#design{padding:14px}.jump{display:block}}
</style></head>
<body>
<main>
<form id="design" onsubmit="return false">
<h1>My Mobile App</h1>
<p>Choose a concept and arrange the home screen. All five use the same fictional shop. Changes last until you close or refresh this page.</p>
<a class="jump" href="#stage">Jump to phone preview ↓</a>
@include('ra.mobile-builder.editor')
<label>Shop colour <input name="colour" type="color" value="{{ $brand['colour'] }}"></label>
<p>The first design uses the shop colour. Every design uses it in the service screens.</p>
<a class="jump" href="#stage">View layout ↓</a>
</form>
<div id="stage">
@include('ra.mobile-builder.concept')
<button id="review" type="button">Submit App for Review · Demo</button>
<div id="review-note" role="status" hidden></div>
<p>Offline demo · No data is sent or saved.</p>
<a href="#design" class="jump">Edit layout ↑</a>
</div>
</main>
<script>
const note=document.querySelector('#review-note');
window.showReview=(name,services,bottom)=>{
 note.hidden=true;
 document.querySelector('#review').onclick=()=>{
   note.hidden=false;
   note.textContent=services.length?name+' · Home tiles: '+services.join(', ')+'. Navigation: Home, '+bottom.join(', ')+'. In POS the owner confirms this version and requirements for staff review. A manager coordinates the quote and any future store submission. Nothing has been submitted.':'Choose at least one service.';
   note.scrollIntoView({block:'nearest'})
 }
}
</script>
@include('ra.mobile-builder.customize')
</body></html>
