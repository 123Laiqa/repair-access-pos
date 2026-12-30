<section class="sid-card" id="sid-told" @if($row?->notice_at) hidden @endif>
<h2>Tell the seller first</h2>
<p class="sid-notice" id="sid-notice" style="white-space:pre-line">{{ $notice }}</p>
<div class="sid-pad"><canvas id="sid-pad" aria-label="Signature box"></canvas><span>The seller can sign here</span></div>
<button type="button" class="sid-link" id="sid-clear">Clear the signature</button>
<label class="sid-check"><input type="checkbox" id="sid-ok"> No signature: I read this to the seller and they are happy with it</label>
<button type="button" class="sid-main" id="sid-next" disabled>Next</button>
</section>
