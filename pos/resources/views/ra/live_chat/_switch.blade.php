{{-- The one website chat switch: shown in Live Chat settings and in Website settings, saved in the same place. --}}
<style>.lcs{display:grid;gap:10px}.lcs label{display:flex;gap:10px;align-items:flex-start;font-weight:400;min-height:32px;margin:0}.lcs input{width:20px;height:20px;min-height:0;flex:none;margin:2px 0 0}.lcs fieldset{border:0;padding:0;margin:8px 0 0;display:grid;gap:8px}.lcs legend{font-weight:600;padding:0;margin-bottom:6px}.lcs .lcs-in{margin-left:30px}</style>
<div class="lcs">
<input type="hidden" name="enabled" value="0">
<label><input type="checkbox" name="enabled" value="1" @checked($s->enabled)> <span><b>Show the chat button on my websites</b><br>Customers write to you there, and you answer in your POS.</span></label>
@unless(\App\Services\RaAppWeb::noEva())
<fieldset><legend>Can Eva reply?</legend>
<label><input type="radio" name="eva_mode" value="off" @checked($eva->mode === 'off')> <span>No. My team answers every chat</span></label>
<label><input type="radio" name="eva_mode" value="ask" @checked($eva->mode === 'ask')> <span>Ask me first. Eva writes a reply and we tap to send it</span></label>
<label><input type="radio" name="eva_mode" value="auto" @checked($eva->mode === 'auto')> <span>Yes, by herself, for the things ticked here</span></label>
</fieldset>
<fieldset class="lcs-in"><legend>Eva may answer by herself</legend>
@foreach(\App\Services\RaLiveChatEva::TOPICS as $k => $l)<label><input type="checkbox" name="eva_topics[]" value="{{ $k }}" @checked(in_array($k, $eva->topics, true))> <span>{{ $l }}</span></label>@endforeach
</fieldset>
<p class="muted">Eva only uses prices and hours already on your website. Customers are told she is automated and can ask for a person. Everything else waits for your team. There is no charge.</p>
@endunless
</div>
