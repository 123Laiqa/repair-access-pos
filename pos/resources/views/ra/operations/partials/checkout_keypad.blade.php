<div class="ck-keys" id="ck-keys" role="group" aria-label="Number pad"><output id="ck-many" aria-live="polite"></output>
@foreach([7,8,9,4,5,6,1,2,3] as $k)<button type="button" data-k="{{ $k }}">{{ $k }}</button>@endforeach
<button type="button" class="w" data-k="c">Clear</button><button type="button" data-k="0">0</button><button type="button" class="w" data-k="find">Find</button></div>
