@php
$ecBody = old('body_html') !== null ? \App\Services\RaEmailTemplates::sanitise((string) old('body_html')) : ($errors->any() ? '' : (string) ($pre['body_html'] ?? ''));
$ecQuoted = in_array($mode, ['reply', 'replyall', 'forward'], true) && !$draftId ? $quoted : '';
$ecStart = ['html' => $ecBody, 'insert' => $errors->any() ? null : ($insertTemplate ?? null), 'mode' => $mode, 'quoted' => $ecQuoted];
@endphp
<script>
(function(){
var E={{ \Illuminate\Support\Js::from($editor) }},START={{ \Illuminate\Support\Js::from($ecStart) }},URL_C={{ \Illuminate\Support\Js::from(route('ra.email.customers')) }},URL_S={{ \Illuminate\Support\Js::from(preg_replace('#/0$#', '', route('ra.email.suppliers.show', 0))) }};
var $=function(i){return document.getElementById(i)},form=$('ec-form'),frame=$('ec-frame'),ta=$('body'),subj=$('subject'),to=$('to');
var on=false,box=null,head=null,cust={},rec={},records=[],picked=false,subjTpl='',cat='repairs',subjSet=null,customerId=null,seq=0;
var esc=function(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})};
var name=function(k){return '['+k.replace(/_/g,' ')+']'};
var val=function(k){return rec[k]||cust[k]||E.values[k]||''};
var RX=new RegExp('\\[('+E.keys.map(function(k){return k.replace(/_/g,'[_ ]')}).join('|')+')\\]','g');

// ---- the email box: the shop's design in a frame, with only the message part editable ----
function open(html){
  var d=frame.contentDocument;d.open();
  d.write(E.shell.replace('<head>','<head><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src * data:; style-src \'unsafe-inline\'">'));d.close();
  var w=d.createTreeWalker(d.body,4),n,hs=[];box=null;head=null;
  while(n=w.nextNode()){if(n.data.indexOf('%%RA-BODY%%')>-1&&!box)box=n.parentNode;else if(n.data.indexOf('%%RA-SUBJECT%%')>-1)hs.push(n.parentNode)}
  head=hs[hs.length-1]||null;hs.forEach(function(h){h.textContent=''});
  var ps=box.getAttribute('style')||'',as=(box.querySelector('a')||box).getAttribute('style')||'',st=d.createElement('style');box=box.parentNode;
  st.textContent='.ec-b p,.ec-b li{'+ps+'}.ec-b li{margin:0 0 4px}.ec-b ul,.ec-b ol{margin:0 0 14px;padding-left:22px}.ec-b a{'+as+'}.ec-b{outline:2px dashed #9cc3ec;outline-offset:8px;min-height:90px}.ec-b:focus{outline-color:#1668c0}.ec-b span[data-ph].miss{background:#ffe58a;color:#5c4400;border-radius:3px}';
  d.head.appendChild(st);box.className='ec-b';box.setAttribute('contenteditable','true');box.setAttribute('role','textbox');box.setAttribute('aria-multiline','true');box.setAttribute('aria-label','Message');
  box.innerHTML=marks(html)||'<p><br></p>';
  try{d.execCommand('defaultParagraphSeparator',false,'p')}catch(e){}
  box.addEventListener('input',changed);
  box.addEventListener('paste',function(e){e.preventDefault();var t=(e.clipboardData||window.clipboardData).getData('text/plain');d.execCommand('insertText',false,t)});
  d.addEventListener('click',function(e){if(e.target.closest&&e.target.closest('a'))e.preventDefault()});
  Array.prototype.forEach.call(d.images,function(i){i.addEventListener('load',size)});
}
function marks(h){return h.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/g,function(m,k){return name(k)}).replace(RX,function(m,k){return '<span data-ph="'+k.replace(/ /g,'_')+'"></span>'})}
function show(html){on=true;$('ec-designed').hidden=false;ta.hidden=true;$('ec-plain-note').hidden=true;open(html);fill()}
function plain(){on=false;ta.value=box?box.innerText.trim():ta.value;$('ec-designed').hidden=true;ta.hidden=false;$('ec-plain-note').hidden=false;$('body_html').value='';missing()}
function size(){if(!on)return;frame.style.height='0';frame.style.height=Math.max(420,frame.contentDocument.documentElement.scrollHeight+4)+'px'}
function changed(){size();missing()}

// ---- filling in the details ----
function fill(){
  if(subjTpl&&(subjSet===null||subj.value===subjSet)){subjSet=subjTpl.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/g,function(m,k){return val(k)||name(k)}).slice(0,250);subj.value=subjSet}
  if(on)Array.prototype.forEach.call(box.querySelectorAll('span[data-ph]'),function(s){
    if(s.dataset.v!==undefined&&s.innerText.trim()!==s.dataset.v.trim())return; // changed by hand: leave it
    var k=s.dataset.ph,v=val(k);s.className=v?'':'miss';s.innerHTML=esc(v||name(k)).replace(/\r?\n/g,'<br>');s.dataset.v=s.innerText});
  heading();changed();
}
function heading(){if(on&&head)head.textContent=subj.value}
function left(){var t=(subj.value+'\n'+(on?box.innerText:ta.value)).replace(/^>.*$/gm,''),o=[];t.replace(RX,function(m,k){k=k.replace(/_/g,' ');if(o.indexOf(k)<0)o.push(k)});return o}
function missing(){var l=left(),e=$('ec-left');e.hidden=!l.length;e.textContent=l.length?'Still to fill in: '+l.join(', ')+'. Type over the yellow text'+(customerId?'.':', or choose who it is for.'):''}
function needed(){var t=subjTpl+' '+(on?Array.prototype.map.call(box.querySelectorAll('span[data-ph]'),function(s){return '{'+'{'+s.dataset.ph+'}}'}).join(' '):'');return E.keys.filter(function(k){return new RegExp('\\{\\{\\s*'+k+'\\s*\\}\\}').test(t)})}
function best(){ // the record with the most of the details this template asks for; one of the template's own kind wins a tie, then the newest
  if(!records.length||picked)return;var ks=needed(),b=0,s=-1;
  records.forEach(function(r,i){var n=ks.filter(function(k){return r.values[k]}).length+(r.kind===cat?.5:0)+(/^Repair /.test(r.label)?.1:0);if(n>s){s=n;b=i}});
  $('ec-record').value=String(b);rec=records[b].values;
}
function insert(ref){
  var t=E.templates[ref];if(!t)return;var q=START.quoted.trim();cat=t.cat;
  if(START.mode==='new'){subjTpl=t.subject;subjSet=null}
  if(START.mode==='new'&&!t.subject)subjTpl='';
  show(t.body+(q?'<p>'+esc(q).replace(/\r?\n/g,'<br>')+'</p>':''));best();fill();
}
$('ec-insert').onclick=function(){var v=$('ec-template').value;if(v)insert(v);else $('ec-template').focus()};
$('ec-use-design').onclick=function(){show(ta.value.trim()?ta.value.trim().split(/\n{2,}/).map(function(p){return '<p>'+esc(p).replace(/\r?\n/g,'<br>')+'</p>'}).join(''):'')};
$('ec-use-plain').onclick=plain;
subj.addEventListener('input',function(){heading();missing()});ta.addEventListener('input',missing);window.addEventListener('resize',size);
Array.prototype.forEach.call(document.querySelectorAll('[data-ec-cmd]'),function(b){b.addEventListener('mousedown',function(e){e.preventDefault()});b.onclick=function(){
  var d=frame.contentDocument,c=b.dataset.ecCmd,v=null;box.focus();
  if(c==='link'){var sel=d.getSelection();if(!sel||sel.isCollapsed){alert('Select the words to link first.');return}v=prompt('Web address','https://');if(!v||!/^(https:\/\/|mailto:|tel:)\S+$/i.test(v))return;c='createLink'}
  d.execCommand(c,false,v);changed()}});

// ---- customers ----
function get(u){return fetch(u,{headers:{Accept:'application/json'},credentials:'same-origin'}).then(function(r){if(!r.ok)throw 0;return r.json()})}
function mode(m){Array.prototype.forEach.call(document.querySelectorAll('[data-ec-mode]'),function(b){b.setAttribute('aria-pressed',b.dataset.ecMode===m)});
  $('ec-customer').hidden=m!=='customer';$('ec-typed').hidden=m==='customer';if(m==='customer'&&!customerId)find()}
function find(){var n=++seq,l=$('ec-results');get(URL_C+'?q='+encodeURIComponent($('ec-search').value)).then(function(j){if(n!==seq)return;l.innerHTML='';
  if(!j.customers.length){l.innerHTML='<li><p>Nobody found. You can type an email instead.</p></li>';return}
  j.customers.forEach(function(c){var li=document.createElement('li'),b=document.createElement('button');b.type='button';b.innerHTML='<b>'+esc(c.name||'No name')+'</b>'+(c.supplier?' <span class="pill">Supplier</span>':'')+'<small>'+esc([c.email||'No email saved',c.phone].filter(Boolean).join(' · '))+'</small>';b.onclick=function(){choose(c.id,false,c.supplier)};li.appendChild(b);l.appendChild(li)})})
  .catch(function(){if(n===seq)l.innerHTML='<li><p>Could not load your customers. Please try again.</p></li>'})}
function choose(id,quiet,sup){get((sup?URL_S:URL_C)+'/'+id).then(function(j){
  customerId=(sup?'s':'')+id;cust=j.values;records=j.records;picked=false;rec={};
  if(!quiet)to.value=j.customer.email;
  $('ec-name').textContent=j.customer.name;$('ec-contact').textContent=[j.customer.email||'No email saved',j.customer.phone].filter(Boolean).join(' · ');
  $('ec-find').hidden=true;$('ec-picked').hidden=false;$('ec-about').hidden=!records.length;
  $('ec-record').innerHTML=records.map(function(r,i){return '<option value="'+i+'">'+esc(r.label)+'</option>'}).join('')+'<option value="">Nothing in particular</option>';
  best();fill();
  if(!j.customer.email&&!quiet){mode('typed');to.focus();to.placeholder='No email saved for '+j.customer.name+'. Type it here';}else mode('customer');
}).catch(function(){if(!quiet)alert('Could not open that customer. Please try again.')})}
function forget(){customerId=null;cust={};rec={};records=[];picked=false;$('ec-find').hidden=false;$('ec-picked').hidden=true;fill()}
Array.prototype.forEach.call(document.querySelectorAll('[data-ec-mode]'),function(b){b.onclick=function(){mode(b.dataset.ecMode)}});
var tm;$('ec-search').addEventListener('input',function(){clearTimeout(tm);tm=setTimeout(find,250)});
$('ec-search').addEventListener('keydown',function(e){if(e.key==='Enter')e.preventDefault()});
$('ec-change').onclick=function(){forget();to.value='';$('ec-search').value='';find();$('ec-search').focus()};
$('ec-record').onchange=function(){picked=true;rec=this.value===''?{}:records[+this.value].values;fill()};
// A typed address that belongs to one saved customer fills the template in too.
function lookup(){var v=to.value.trim();if(!/^[^\s,;@]+@[^\s,;@]+$/.test(v))return;get(URL_C+'?email='+encodeURIComponent(v)).then(function(j){if(j.id&&j.id!==customerId&&to.value.trim()===v)choose(j.id,true)}).catch(function(){})}
to.addEventListener('change',lookup);

form.addEventListener('submit',function(e){
  var draft=e.submitter&&e.submitter.value==='draft',l=left();
  if(!draft&&l.length){e.preventDefault();missing();(on?$('ec-left'):ta).scrollIntoView({block:'center'});if(!on)alert('Fill these in before sending: '+l.join(', '));return}
  if(!on){$('body_html').value='';return}
  $('body_html').value=clean(box);ta.value=box.innerText.trim();
});
// Only simple formatting is sent; the server cleans it again.
function clean(n){var out='';Array.prototype.forEach.call(n.childNodes,function(c){
  if(c.nodeType===3){out+=esc(c.data);return}if(c.nodeType!==1)return;
  var t=c.tagName.toLowerCase(),i=clean(c);if(t==='br'){out+='<br>';return}if(t==='div')t='p';
  if(t==='a')out+='<a href="'+esc(c.getAttribute('href')||'')+'">'+i+'</a>';
  else if(['p','strong','b','em','i','ul','ol','li'].indexOf(t)>-1)out+='<'+t+'>'+i+'</'+t+'>';else out+=i});return out}

if(START.html)show(START.html);else if(START.insert)insert(START.insert);
if(to.value.trim())lookup();else if(START.mode==='new'||START.mode==='forward')mode('customer');
})();
</script>
