{{-- Notes and coins. Fills in the amount above it; with nothing typed the amount can still be entered by hand. --}}
<details class="tc-count" data-tc-count="{{ $for }}"><summary>Count notes and coins</summary>
<div class="tc-grid">@foreach(\App\Services\Till\RaTillCare::CASH as $p => $n)<label><span>{{ $n }}</span><input type="number" name="counts[{{ $p }}]" data-p="{{ $p }}" min="0" max="100000" step="1" inputmode="numeric" placeholder="0"></label>@endforeach</div>
<p class="tc-sum" aria-live="polite">Total £0.00</p></details>
@once
<style>.tc-count{margin:4px 0 14px;border:1px solid var(--stroke);border-radius:10px;padding:10px 14px}.tc-count summary{cursor:pointer;font-weight:600;min-height:28px}.tc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px;margin-top:12px}.tc-grid label{display:flex;align-items:center;gap:8px;margin:0}.tc-grid span{width:38px;font-weight:700;text-align:right}.tc-grid input{min-width:0;width:100%;min-height:44px;margin:0}.tc-sum{font-weight:700;margin:12px 0 0}</style>
<script>document.addEventListener('input',e=>{const box=e.target.closest('[data-tc-count]');if(!box)return;let p=0;box.querySelectorAll('input[data-p]').forEach(i=>p+=Number(i.dataset.p)*Math.max(0,Math.floor(Number(i.value)||0)));box.querySelector('.tc-sum').textContent='Total £'+(p/100).toFixed(2);const a=document.getElementById(box.dataset.tcCount);if(a)a.value=(p/100).toFixed(2)});</script>
@endonce
