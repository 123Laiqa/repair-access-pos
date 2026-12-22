// The customer picks a screen or window in Chrome's own box. Pictures go out every 2.5 seconds while this window stays open.
const $ = (id) => document.getElementById(id);
const send = (msg) => chrome.runtime.sendMessage(msg).then((r) => { if (r && r.error) throw new Error(r.error); return r; });
const notes = { private: 'Hidden from your helper: a password, card or code box is showing.', paused: 'Paused. Your helper can’t see your screen.' };
let surface = 'browser', stream = null, paused = false;

const stop = () => { if (stream) stream.getTracks().forEach((t) => t.stop()); stream = null; window.close(); };

// If Chrome restarts the extension in the background, join it again, so that closing this window is always noticed.
function join() { chrome.runtime.connect({ name: 'screen' }).onDisconnect.addListener(() => { if (stream) setTimeout(join, 500); }); }

async function frame() {
  if (!stream) return;
  try {
    let { note } = await send({ type: 'screen-check', surface });
    if (note === 'stopped') return stop();
    if (note === null) {
      const v = $('video'), c = document.createElement('canvas'), k = Math.min(1, 1280 / v.videoWidth);
      c.width = Math.round(v.videoWidth * k); c.height = Math.round(v.videoHeight * k);
      c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
      note = (await send({ type: 'screen-frame', surface, image: c.toDataURL('image/jpeg', 0.5) })).note;
    } else await send({ type: 'screen-frame', surface });
    if (note === 'stopped') return stop();
    $('status').textContent = notes[note] || 'Your helper can see this.';
    $('error').textContent = '';
  } catch (e) { $('error').textContent = e.message; }
  setTimeout(frame, 2500);
}

$('start').addEventListener('click', async () => {
  $('error').textContent = '';
  try {
    stream = await navigator.mediaDevices.getDisplayMedia({ video: { frameRate: 5 }, audio: false });
    stream.getVideoTracks()[0].addEventListener('ended', stop);
    surface = stream.getVideoTracks()[0].getSettings().displaySurface || 'browser';
    $('video').srcObject = stream;
    await $('video').play();
    await send({ type: 'screen-start' });
    join();
    for (const id of ['pause', 'stop', 'video']) $(id).hidden = false;
    $('start').hidden = true;
    frame();
  } catch (e) {
    if (stream) stream.getTracks().forEach((t) => t.stop());
    stream = null;
    $('error').textContent = e.name === 'NotAllowedError' ? 'Nothing was shared.' : e.message;
  }
});
$('pause').addEventListener('click', async () => {
  paused = !paused;
  $('pause').textContent = paused ? 'Carry on sharing' : 'Pause';
  $('status').textContent = paused ? notes.paused : '';
  await send({ type: 'screen-pause', on: paused }).catch((e) => { $('error').textContent = e.message; });
});
$('stop').addEventListener('click', stop);
