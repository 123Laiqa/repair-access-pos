// The phone itself turns speech into words and words into speech. No sound is sent to Repair Access.
import * as Speech from 'expo-speech';
import { ExpoSpeechRecognitionModule as Ear } from 'expo-speech-recognition';

export const canListen = () => { try { return !!Ear && Ear.isRecognitionAvailable(); } catch (e) { return false; } };
export async function allowed() { const p = await Ear.requestPermissionsAsync(); return p.granted; }

/** Listens once. Resolves { text, seconds }; text is empty when nothing was said. onWords shows words as they arrive. */
export function listen(onWords) {
  let stop = () => {};
  const done = new Promise((resolve, reject) => {
    const began = Date.now(); let text = '', over = false; const subs = [];
    const finish = e => { if (over) return; over = true; subs.forEach(s => s.remove()); e ? reject(e) : resolve({ text: text.trim(), seconds: Math.max(1, Math.round((Date.now() - began) / 1000)) }); };
    subs.push(Ear.addListener('result', e => { const t = e.results && e.results[0] && e.results[0].transcript; if (t) { text = t; onWords(t); } }));
    subs.push(Ear.addListener('end', () => finish()));
    subs.push(Ear.addListener('error', e => finish(['no-speech', 'aborted', 'speech-timeout'].includes(e.error) ? null : new Error(e.error === 'not-allowed' ? 'Allow the microphone in your phone settings to talk.' : 'I couldn’t hear you. Try again, or type instead.'))));
    stop = cancel => { if (cancel) text = ''; try { cancel ? Ear.abort() : Ear.stop(); } catch (e) { /* already stopped */ } setTimeout(finish, 1500); };
    try { Ear.start({ lang: 'en-GB', interimResults: true, continuous: false, maxAlternatives: 1 }); } catch (e) { finish(new Error('Voice isn’t available on this phone. You can still type.')); }
  });
  return { done, stop: cancel => stop(cancel) };
}

export const say = text => new Promise(resolve => {
  // Page addresses are shown on screen, not read out.
  const words = text.split('\n').map(l => l.replace(/: \/\S+$/, '')).join('. ');
  Speech.speak(words, { language: 'en-GB', onDone: resolve, onStopped: resolve, onError: resolve });
});
export const hush = () => Speech.stop();
