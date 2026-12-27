@php($at = \App\Support\RaWindowsTill::posAddress())
<section class="card wa" id="windows-app" aria-labelledby="windows-heading">
<style>.wa h2 .pill{margin-left:6px;vertical-align:middle}.wa ol{margin:12px 0 0;padding-left:22px}.wa li{margin:0 0 10px}.wa-top{display:flex;gap:20px;flex-wrap:wrap;align-items:center;justify-content:space-between}.wa-top p{max-width:62ch;margin:6px 0}.wa-warn{background:#fff7e6;border:1px solid #f5c26b;color:#5c3900;border-radius:12px;padding:12px 16px;margin:14px 0}.wa-warn p{margin:6px 0 0}.wa-at{display:inline-flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:6px}.wa-at code{overflow-wrap:anywhere;background:#eef4fb;border-radius:8px;padding:8px 10px;font-size:15px}.wa-sum{overflow-wrap:anywhere}</style>
<div class="wa-top"><div><h2 id="windows-heading">Download the Windows app <span class="pill pending">Early version</span></h2>
<p>The POS in its own window on a Windows computer. If the internet drops, it can keep taking cash sales and repair bookings.</p></div>
<div><a class="btn" href="{{ route('ra.devices.windows') }}">Download for Windows</a><p class="tiny">Version {{ $b['version'] }}, {{ $b['mb'] }} MB</p></div></div>
<div class="wa-warn"><strong>Windows will warn you about this app</strong>
<p>The app has no certificate yet, so Windows does not know who made it. Only open it if you downloaded it from this page.</p>
<p>Some Windows 11 computers have Smart App Control on and block the app completely. If yours does, keep using the POS in your browser. Please don't switch Windows security off for it.</p></div>
<ol><li>Open the file you downloaded. On “Windows protected your PC”, choose <b>More info</b>, then <b>Run anyway</b>.</li>
<li>When the app asks for the POS address, enter this one, even if your shop has its own POS address:<br><span class="wa-at"><code id="wa-address">{{ $at }}</code> <button type="button" class="btn soft small" id="wa-copy">Copy</button> <span role="status" class="tiny" id="wa-said"></span></span></li>
<li>The app shows an 8-character code. Enter it under <b>Approve a new till</b> below, within 15 minutes.</li></ol>
<details><summary>Check the file is the right one</summary><p class="tiny wa-sum">{{ $b['file'] }}<br>{{ number_format($b['bytes']) }} bytes<br>SHA-256: {{ $b['sha256'] }}</p></details>
<script>document.getElementById('wa-copy').addEventListener('click',async()=>{const c=document.getElementById('wa-address'),s=document.getElementById('wa-said');try{await navigator.clipboard.writeText(c.textContent);s.textContent='Copied'}catch(e){getSelection().selectAllChildren(c);s.textContent='Selected. Press Ctrl and C to copy.'}});</script>
</section>
