/*
 * Repair Access POS: scan a barcode or IMEI with the phone or tablet camera.
 * Any <input data-camera-scan> gets a "Scan with camera" button. The code fills the field and, for fields marked
 * data-camera-scan="enter", presses Enter so the till's Scanner mode adds the item. Nothing leaves the device: frames
 * are read in the browser. Uses the built-in BarcodeDetector where the browser has one, otherwise the bundled ZXing.
 *
 * data-camera-scan="imei" takes only real IMEIs and ignores every other barcode on the box. When a box or a *#06# screen shows
 * two, both are taken: a "ra:imeis" event tells the page, and if nobody handles it the field (and the one named in
 * data-camera-second) is filled and its form sent. data-camera-auto opens the camera by itself on a phone or tablet.
 */
(function () {
  'use strict';
  var script = document.currentScript;
  var zxingSrc = script && script.dataset.zxing;
  var FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'qr_code', 'itf', 'data_matrix'];
  var zxingLoading = null;

  function canUseCamera() {
    return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia) && window.isSecureContext !== false;
  }

  function loadZxing() {
    if (window.ZXing) return Promise.resolve(window.ZXing);
    if (!zxingSrc) return Promise.reject(new Error('No barcode reader available'));
    if (!zxingLoading) {
      zxingLoading = new Promise(function (resolve, reject) {
        var s = document.createElement('script');
        s.src = zxingSrc; s.async = true;
        s.onload = function () { window.ZXing ? resolve(window.ZXing) : reject(new Error('Barcode reader failed to load')); };
        s.onerror = function () { zxingLoading = null; reject(new Error('Barcode reader failed to load')); };
        document.head.appendChild(s);
      });
    }
    return zxingLoading;
  }

  function nativeDetector() {
    if (!('BarcodeDetector' in window)) return Promise.resolve(null);
    return window.BarcodeDetector.getSupportedFormats().then(function (supported) {
      var wanted = FORMATS.filter(function (f) { return supported.indexOf(f) !== -1; });
      if (wanted.indexOf('ean_13') === -1 && wanted.indexOf('code_128') === -1) return null;
      var d = new window.BarcodeDetector({ formats: wanted });
      return function (video) {
        return d.detect(video).then(function (codes) {
          if (many()) return codes.map(function (c) { return c.rawValue; }).join('\n') || null;
          return codes.length ? codes[0].rawValue : null;
        });
      };
    }).catch(function () { return null; });
  }

  function zxingDetector() {
    return loadZxing().then(function (Z) {
      var hints = new Map();
      hints.set(Z.DecodeHintType.TRY_HARDER, true);
      var reader = new Z.MultiFormatReader();
      reader.setHints(hints);
      var canvas = document.createElement('canvas');
      var ctx = canvas.getContext('2d', { willReadFrequently: true });
      return function (video) {
        var w = video.videoWidth, h = video.videoHeight;
        if (!w || !h) return Promise.resolve(null);
        var scale = Math.min(1, 1280 / Math.max(w, h));
        canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
        if (many()) return Promise.resolve(parts(Z, reader, canvas, ctx, video, w, h));
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        try {
          var bitmap = new Z.BinaryBitmap(new Z.HybridBinarizer(new Z.HTMLCanvasElementLuminanceSource(canvas)));
          return Promise.resolve(reader.decodeWithState(bitmap).getText());
        } catch (e) {
          return Promise.resolve(null); // nothing readable in this frame
        } finally {
          reader.reset();
        }
      };
    });
  }

  function many() { return !!target && target.dataset.cameraScan === 'imei'; }

  // ZXing gives one code a picture, so a box with several is read whole and then in five bands.
  function parts(Z, reader, canvas, ctx, video, w, h) {
    var got = [];
    [[0, 1], [0, .34], [.17, .34], [.33, .34], [.5, .34], [.66, .34]].forEach(function (p) {
      var scale = Math.min(1, 1280 / Math.max(w, h));
      canvas.width = Math.round(w * scale); canvas.height = Math.max(1, Math.round(h * p[1] * scale));
      ctx.drawImage(video, 0, h * p[0], w, h * p[1], 0, 0, canvas.width, canvas.height);
      try {
        got.push(reader.decodeWithState(new Z.BinaryBitmap(new Z.HybridBinarizer(new Z.HTMLCanvasElementLuminanceSource(canvas)))).getText());
      } catch (e) { /* nothing readable in this band */ } finally { reader.reset(); }
    });
    return got.join('\n') || null;
  }

  // The real IMEIs in what was read: 15 digits on their own with a correct check digit.
  function imeis(text) {
    return (String(text || '').match(/\d+/g) || []).filter(function (d, at, all) {
      if (d.length !== 15 || /^(\d)\1+$/.test(d) || all.indexOf(d) !== at) return false;
      for (var i = 0, sum = 0; i < 15; i++) { var n = +d[i]; if (i % 2) { n *= 2; if (n > 9) n -= 9; } sum += n; }
      return sum % 10 === 0;
    });
  }

  function detector() {
    return nativeDetector().then(function (d) { return d || zxingDetector(); });
  }

  var overlay, video, statusEl, stream, timer, target;

  function build() {
    if (overlay) return;
    overlay = document.createElement('div');
    overlay.className = 'ra-camscan';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-label', 'Scan with camera');
    overlay.style.cssText = 'position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,.92);display:none;flex-direction:column;align-items:center;justify-content:center;padding:16px;gap:12px';
    overlay.innerHTML = '<video playsinline muted style="width:min(100%,520px);max-height:65vh;border-radius:12px;background:#000"></video>'
      + '<p class="ra-camscan-status" aria-live="polite" style="color:#fff;margin:0;text-align:center">Point the camera at the barcode.</p>'
      + '<button type="button" class="btn light">Close</button>';
    document.body.appendChild(overlay);
    video = overlay.querySelector('video');
    statusEl = overlay.querySelector('.ra-camscan-status');
    overlay.querySelector('button').addEventListener('click', stop);
    overlay.addEventListener('keydown', function (e) { if (e.key === 'Escape') stop(); });
  }

  function stop() {
    if (timer) { clearTimeout(timer); timer = null; }
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    if (video) video.srcObject = null;
    if (overlay) overlay.style.display = 'none';
    if (target) target.focus();
  }

  function found(code) {
    var input = target;
    stop();
    if (!input) return;
    if (input.tagName === 'TEXTAREA') {
      var lines = input.value.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
      if (lines.indexOf(code) === -1) lines.push(code);
      input.value = lines.join('\n') + '\n';
    } else {
      input.value = code;
    }
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    if (input.dataset.cameraScan === 'submit' && input.form) {
      if (input.form.requestSubmit) input.form.requestSubmit(); else input.form.submit();
    } else if (input.dataset.cameraScan === 'enter') {
      input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', code: 'Enter', keyCode: 13, which: 13, bubbles: true, cancelable: true }));
    }
    if (navigator.vibrate) navigator.vibrate(60);
  }

  // One IMEI is enough, but give a box with two a moment to show the other.
  var kept = [], until = 0;
  function gather(text) {
    imeis(text).forEach(function (i) { if (kept.indexOf(i) === -1) kept.push(i); });
    if (kept.length && !until) { until = Date.now() + 1200; statusEl.textContent = 'Got it. Looking for a second IMEI…'; }
    if (!kept.length && text) statusEl.textContent = 'That is another barcode. Point the camera at the IMEI.';
    return kept.length > 1 || (until && Date.now() > until);
  }

  function foundImeis(list) {
    var input = target;
    stop();
    if (!input) return;
    if (navigator.vibrate) navigator.vibrate(60);
    var e = new CustomEvent('ra:imeis', { bubbles: true, cancelable: true, detail: { imeis: list } });
    if (!input.dispatchEvent(e)) return;
    input.value = list[0];
    var other = input.dataset.cameraSecond && document.querySelector(input.dataset.cameraSecond);
    if (other) other.value = list[1] || '';
    if (input.form) { if (input.form.requestSubmit) input.form.requestSubmit(); else input.form.submit(); }
  }

  function start(input, byItself) {
    kept = []; until = 0;
    build();
    target = input;
    overlay.style.display = 'flex';
    statusEl.textContent = 'Starting the camera…';
    overlay.querySelector('button').focus();
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false })
      .then(function (s) {
        stream = s;
        video.srcObject = s;
        return video.play();
      })
      .then(detector)
      .then(function (detect) {
        statusEl.textContent = many() ? 'Point the camera at the IMEI.' : 'Point the camera at the barcode.';
        var tick = function () {
          if (!stream) return;
          detect(video).then(function (code) {
            if (!stream) return;
            if (many()) { if (gather(code)) foundImeis(kept.slice(0, 2)); else timer = setTimeout(tick, 120); return; }
            if (code) found(String(code).trim()); else timer = setTimeout(tick, 200);
          }, function () { timer = setTimeout(tick, 400); });
        };
        tick();
      })
      .catch(function (e) {
        var denied = e && (e.name === 'NotAllowedError' || e.name === 'SecurityError');
        statusEl.textContent = denied ? 'Camera access was refused. Allow the camera for this site in your browser settings, or type the code.'
          : 'The camera could not start on this device. Type the code instead.';
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
        if (byItself) { // nobody pressed the button, so don't leave a dark screen in the way: say it beside the field
          var note = document.createElement('p'); note.className = 'sub'; note.setAttribute('role', 'status'); note.textContent = 'The camera did not open. Type the IMEI in the box.';
          stop(); input.form ? input.form.appendChild(note) : input.insertAdjacentElement('afterend', note);
        }
      });
  }

  function attach(input) {
    if (input.dataset.cameraScanReady) return;
    input.dataset.cameraScanReady = '1';
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'btn light small ra-camscan-open';
    b.textContent = 'Scan with camera';
    b.setAttribute('aria-label', 'Scan ' + ((input.labels && input.labels[0] && input.labels[0].textContent.trim()) || 'code') + ' with camera');
    b.style.marginTop = '6px';
    b.addEventListener('click', function () { if (!input.disabled) start(input); });
    input.insertAdjacentElement('afterend', b);
  }

  function init() {
    if (!canUseCamera()) return; // no camera API (or not https): the button is not shown
    document.querySelectorAll('input[data-camera-scan], textarea[data-camera-scan]').forEach(attach);
    var auto = document.querySelector('input[data-camera-auto]');
    if (auto && window.matchMedia && matchMedia('(pointer: coarse)').matches) start(auto, true);
  }

  window.RaCameraScan = { init: init, start: start, stop: stop };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
