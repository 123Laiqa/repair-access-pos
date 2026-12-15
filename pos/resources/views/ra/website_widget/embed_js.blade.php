(function(){var s=document.currentScript;if(!s)return;var host=document.querySelector('[data-repair-access-widget]')||s.parentNode;
var f=document.createElement('iframe');f.src={!! json_encode($src, JSON_UNESCAPED_SLASHES) !!};f.title='Repair booking';f.loading='lazy';
f.style.cssText='width:100%;min-height:560px;border:0;display:block';f.setAttribute('allow','');
if(host===s.parentNode){s.parentNode.insertBefore(f,s.nextSibling);}else{host.appendChild(f);}
window.addEventListener('message',function(e){if(e.origin!=={!! json_encode(rtrim($origin, "/"), JSON_UNESCAPED_SLASHES) !!}||e.source!==f.contentWindow)return;
var h=e.data&&e.data.raWidgetHeight;if(typeof h==='number'&&h>200&&h<5000)f.style.height=h+'px';});})();
