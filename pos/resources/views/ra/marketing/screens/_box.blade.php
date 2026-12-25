<link rel="stylesheet" href="{{ asset('css/ra-marketing.css') }}?v={{ filemtime(public_path('css/ra-marketing.css')) }}">
<div id="mk-remind-box">{!! \App\Services\Marketing\Screens\StaffReminders::html() !!}</div>
<script src="{{ asset('js/ra-job-answers.js') }}?v={{ filemtime(public_path('js/ra-job-answers.js')) }}" defer></script>
