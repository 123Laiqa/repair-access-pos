{{-- The Repair Agent chat itself: the same box full size (AI view) and in the corner of every other page. --}}
@php
    $raMe = auth()->user();
    $raBoot = \App\Services\AgentChat\RaAgentChat::boot($raMe) + ['user' => $raMe->id, 'all' => Route::has('ra.all-pages') ? route('ra.all-pages', [], false) : route('ra.pos', [], false), 'open' => $open ?? null, 'chats' => $chats ?? []];
    $raIcon = fn ($d) => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="'.$d.'"/></svg>';
    $raV = fn ($f) => asset($f).'?v='.filemtime(public_path($f));
@endphp
@if($size === 'corner')
<button type="button" class="rc-round" aria-haspopup="dialog" aria-expanded="false" aria-controls="ra-chat" aria-label="Chat with Repair Agent">{!! $raIcon('M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12zM8.5 12h.01M12 12h.01M15.5 12h.01') !!}<i hidden></i></button>
@endif
<section class="rc rc-empty" id="ra-chat" data-size="{{ $size }}" @if($size === 'corner') role="dialog" hidden @endif aria-label="Repair Agent">
@if($size === 'corner')
<div class="rc-head"><b>Repair Agent</b><button type="button" class="rc-expand" aria-label="Open full size">{!! $raIcon('M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7') !!}</button><button type="button" class="rc-x" aria-label="Close chat">{!! $raIcon('M6 6l12 12M18 6L6 18') !!}</button></div>
@endif
<div class="rc-scroll"><h2 class="rc-hello">What do you need done?</h2><div class="rc-starts in"></div><ol class="rc-log" aria-live="polite" aria-label="Conversation"></ol></div>
<div class="rc-foot">
<p class="rc-err" role="alert" hidden></p>
<p class="rc-ptt rc-say" role="status"></p>
<div class="rc-bar"><span class="rc-wave" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span><span><b class="rc-say" role="status"></b><small><span class="rc-time">0:00</span> · <span class="rc-left"></span></small></span>
<button type="button" class="rc-mute" aria-pressed="false" aria-label="Mute my microphone">{!! $raIcon('M12 4a3 3 0 0 0-3 3v4a3 3 0 0 0 6 0V7a3 3 0 0 0-3-3M6 11a6 6 0 0 0 12 0M12 17v3') !!}</button><button type="button" class="rc-end">End</button></div>
<form novalidate>
<div class="rc-chosen" hidden></div>
<textarea rows="1" maxlength="2000" aria-label="Message to Repair Agent" placeholder="Ask anything, or add a file"></textarea>
<div class="rc-tools"><input class="rc-file" type="file" accept=".xlsx,.xls,.csv,image/*" hidden>
<button type="button" class="rc-add" aria-label="Add a file">{!! $raIcon('M12 5v14M5 12h14') !!}</button>
<button type="button" class="rc-grid" aria-label="All pages">{!! $raIcon('M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z') !!}</button><span></span>
<button type="button" class="rc-mic" aria-label="Hold to talk" hidden>{!! $raIcon('M12 4a3 3 0 0 0-3 3v4a3 3 0 0 0 6 0V7a3 3 0 0 0-3-3M6 11a6 6 0 0 0 12 0M12 17v3') !!}<span><b>Hold to talk</b> <span class="rc-pmins"></span></span></button>
<button type="button" class="rc-call" hidden>{!! $raIcon('M6 4h3l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v3a2 2 0 0 1-2 2A15 15 0 0 1 4 6a2 2 0 0 1 2-2') !!}<b>Call</b><span><span class="rc-mins"></span><span class="rc-wide"> left</span></span></button>
<button type="submit" class="rc-send" aria-label="Send" disabled>{!! $raIcon('M12 19V5M6 11l6-6 6 6') !!}</button></div>
</form>
<div class="rc-starts out"></div>
<p class="rc-note rc-voice">Your voice goes to Google while you talk. The words are not saved. Please use made-up examples, not real customer details. @if(\App\Services\AgentPro\EvaHands::on($raMe)) Eva is told page and button names, and the model and repair names on your price sheets, not the rest of your records. @endif</p>
<p class="rc-note rc-team">Our support team can read this chat too.</p>
</div></section>
<script type="application/json" id="ra-chat-boot">{!! json_encode($raBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>
@if(\App\Services\AgentPro\EvaHands::on($raMe)) <script src="{{ $raV('js/ra-eva-hands.js') }}" defer></script> @endif <script src="{{ $raV('js/ra-eva.js') }}" defer></script><script src="{{ $raV('js/ra-agent.js') }}" defer></script>
