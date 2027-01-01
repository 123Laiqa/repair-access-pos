<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Private mobile preview</title>
<p>Open a fresh preview from Mobile App Builder in your POS. Links expire in 90 seconds.</p>
<form method="post" action="/app-preview">@csrf<input type="hidden" name="code"></form>
<script nonce="{{ $nonce }}">
const code=location.hash.slice(1);
history.replaceState(null,'','/app-preview');
if(/^[a-zA-Z0-9]{64}$/.test(code)){document.forms[0].code.value=code;document.forms[0].submit()}
</script></html>
