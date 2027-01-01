{{-- The scanner: camera on a phone, a handheld scanner or typing on a computer. $to = where the IMEI goes. --}}
<form class="ss-box {{ $look ? '' : 'first' }}" method="get" action="{{ $to }}" id="ss-form">
  <label for="ss-imei">{{ $label }}</label>
  <div class="ss-line"><input id="ss-imei" name="imei" inputmode="numeric" autocomplete="off" maxlength="60" placeholder="15 digits" data-camera-scan="imei" data-camera-second="#ss-imei2" @if($auto) data-camera-auto @endif @if($bad) aria-invalid="true" aria-describedby="ss-bad" value="{{ $typed }}" @endif required>
  <input type="hidden" name="imei2" id="ss-imei2" value=""><button class="btn">Find</button></div>
  @if($bad)<p class="ss-bad" id="ss-bad" role="alert">{{ $bad }}</p>@endif
  <p class="sub">Scan the barcode on the box, or dial *#06# on the phone. You can also type the 15 digits here.</p>
</form>
