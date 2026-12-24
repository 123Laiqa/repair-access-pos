{{-- The phone's page, opened from the square code on the computer. No sign-in; it can only send one clip. --}}
@include('ra.videos._head', ['title' => 'Film your video'])
<style>.done{min-height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:32px;gap:12px}.done h1{font-size:30px;line-height:1.2}progress{width:min(280px,80vw);height:10px;accent-color:#1b6fdb}</style></head><body>
@if($t)
<div class="cam" id="cam"><video playsinline muted></video><div class="cam-top"><span>{{ $t['ask'] }}</span><b>{{ $t['say'] }}</b></div>
<div class="cam-low"><button type="button" class="rec-b" data-rec aria-label="Start filming"></button><span data-say role="status">{{ $t['person'] ? 'Customer OK with filming? Tap to start.' : 'Tap to start.' }}</span></div></div>
<main class="done" id="done" hidden><h1 id="h">Sending your clip</h1><progress id="p" max="1" value="0" aria-label="Sending"></progress><p class="soft" id="m">Keep this page open.</p><button class="main" id="again" hidden>Try again</button>
<label class="link" id="pick" hidden>Use the phone's own camera<input type="file" accept="video/*" capture="environment" hidden></label></main>
<script src="{{ asset('js/ra-videos.js') }}?v={{ @filemtime(public_path('js/ra-videos.js')) }}"></script>
<script>
(() => {
  const $ = i => document.getElementById(i), URLS = @json(route('ra.film.piece', $secret)), CSRF = @json(csrf_token()), SECONDS = {{ (int) config('ra_videos.clip_seconds') }};
  let clip = null;
  const panel = (h, m, bar, again) => { $('cam').hidden = true; $('done').hidden = false; $('h').textContent = h; $('m').textContent = m; $('p').hidden = !bar; $('again').hidden = !again; $('pick').hidden = true; };
  async function send() {
    panel('Sending your clip', 'Keep this page open.', true, false);
    try { await RaVideo.send(URLS, CSRF, clip, p => { $('p').value = p; }); clip = null; panel('All done', 'Your video is on the computer. You can close this page.', false, false); }
    catch (e) { panel('Not sent', e.say || 'Something went wrong.', false, true); }
  }
  async function film() {
    $('done').hidden = true; $('cam').hidden = false; const c = RaVideo.camera($('cam'), SECONDS);
    try { clip = await c.clip; } catch (e) { c.stop(); panel('No camera', e.say || 'The camera did not start.', false, true); $('pick').hidden = false; return; }
    send();
  }
  $('again').onclick = () => clip ? send() : film();
  $('pick').querySelector('input').onchange = e => { if (e.target.files[0]) { clip = e.target.files[0]; send(); } };
  film();
})();
</script>
@else
<main class="done"><h1>{{ $used ? 'This clip has been sent' : 'This link has run out' }}</h1><p class="soft">{{ $used ? 'It is on the computer. You can close this page.' : 'Get a new square on the computer and point your camera at it again.' }}</p></main>
@endif
</body></html>
