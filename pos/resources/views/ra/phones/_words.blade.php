{{-- $raWords = [language, parts of the page] --}}
<script>window.raWords={!! json_encode(['lang' => $raWords[0], 'where' => $raWords[1], 'words' => \App\Services\Phones\Words::words($raWords[0]), 'months' => \App\Services\Phones\Words::months($raWords[0])], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('js/ra-words.js') }}?v={{ @filemtime(public_path('js/ra-words.js')) }}"></script>
