{{-- On every POS page while an assistant is connected: something waits for this person's tap. --}}
<div id="ra-connector-waiting" class="notice" role="status" hidden style="background:#fff8e8;border-color:#f0cf93;color:#5c3a02;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap"><span></span><a class="btn small" href="#">Look</a></div>
<style>#ra-connector-waiting[hidden]{display:none!important}</style>
<script>
(()=>{const box=document.getElementById('ra-connector-waiting');if(!box||document.querySelector('[data-connector-card="waiting"]'))return;
const look=async()=>{if(document.hidden)return;try{const r=await fetch(@json(route('ra.connector.waiting', [], false)),{headers:{Accept:'application/json'},credentials:'same-origin'});if(!r.ok)return;const d=await r.json();box.hidden=!d.waiting;if(d.waiting){box.firstElementChild.textContent=d.say+(d.waiting>1?' (and '+(d.waiting-1)+' more)':'');box.lastElementChild.href=d.open;}}catch(e){}};
look();setInterval(look,20000);document.addEventListener('visibilitychange',look);})();
</script>
