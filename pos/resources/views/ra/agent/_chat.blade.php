{{-- The Repair Agent chat itself: the same box full size (AI view) and in the corner of every other page. --}}
@php
    $raMe = auth()->user();
    $raBoot = \App\Services\AgentChat\RaAgentChat::boot($raMe, $size === 'full') + ['user' => $raMe->id, 'all' => Route::has('ra.all-pages') ? route('ra.all-pages', [], false) : route('ra.pos', [], false), 'open' => $open ?? null, 'chats' => $chats ?? [], 'pays' => \App\Services\RaBankTransfer::provable($raMe)];
    $raV = fn ($f) => asset($f).'?v='.filemtime(public_path($f));
@endphp
@if($size === 'corner')
<button type="button" class="rc-round" aria-haspopup="dialog" aria-expanded="false" aria-controls="ra-chat" aria-label="Chat with Repair Agent">@include('ra.agent._icon', ['n' => 'chat'])<i hidden></i></button>
@endif
<section class="rc rc-empty" id="ra-chat" data-size="{{ $size }}" @if($size === 'corner') role="dialog" hidden @endif aria-label="Repair Agent">
@if($size === 'corner')
<div class="rc-head">@include('ra.agent._icon', ['n' => 'slip'])<b>Repair Agent</b><button type="button" class="rc-expand" aria-label="Open full size">@include('ra.agent._icon', ['n' => 'big'])</button><button type="button" class="rc-x" aria-label="Close chat">@include('ra.agent._icon', ['n' => 'x'])</button></div>
@endif
<div class="rc-scroll"><div class="rc-home"><div class="rc-figs"></div><h2 class="rc-hello">Pick a job, or just say it</h2><div class="rc-starts"></div></div><ol class="rc-log" aria-live="polite" aria-label="Conversation"></ol><p class="rc-note rc-team">Our support team can read this chat too. <button type="button" class="rc-report" data-start="{{ \App\Services\AgentChat\RaAgentChat::REPORT }}">Report something Eva said</button></p></div>
<div class="rc-foot">
<p class="rc-note rc-trial" role="status" hidden><span></span> <button type="button" class="rc-up">Upgrade</button></p>
@if($raMe->ra_role === 'owner' && \App\Services\RaBankTransfer::topupsOpen((int) $raMe->ra_shop_id))<p class="rc-note" style="margin:0 0 6px"><a style="color:var(--y)!important;font-weight:600;text-decoration:underline" href="{{ route('ra.billing.bank', [], false) }}#top-up">Top up Eva’s minutes</a></p>@endif
<p class="rc-err" role="alert" hidden></p>
<p class="rc-ptt rc-say" role="status"></p>
<div class="rc-bar"><span class="rc-wave" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span><span class="rc-who"><b class="rc-say" role="status"></b><small>Your voice goes to Google while you talk.</small></span><span class="rc-times"><b class="rc-left"></b><small>On a call for <span class="rc-time">0:00</span></small></span>
<button type="button" class="rc-mute" aria-pressed="false">@include('ra.agent._icon', ['n' => 'mute'])Mute</button><button type="button" class="rc-end">@include('ra.agent._icon', ['n' => 'x'])End call</button></div>
<div class="rc-keys"><form novalidate>
<div class="rc-chosen" hidden></div>
<div class="rc-line"><input class="rc-file" type="file" accept=".xlsx,.xls,.csv,image/*" hidden><button type="button" class="rc-add" aria-label="Add a file">@include('ra.agent._icon', ['n' => 'clip'])<span><span class="rc-wide">Add file</span><span class="rc-short">File</span></span></button>
<textarea rows="1" maxlength="2000" aria-label="Message to Repair Agent" placeholder="Type what you need"></textarea><button type="submit" class="rc-send" disabled>Send</button></div></form>
<button type="button" class="rc-mic" hidden>@include('ra.agent._icon', ['n' => 'mic'])<span><b>Hold to talk</b><small class="rc-pmins"></small></span></button>
<button type="button" class="rc-call" hidden>@include('ra.agent._icon', ['n' => 'call'])<span><b>Call Eva</b><small class="rc-mins"></small></span></button></div>
<p class="rc-note rc-voice"><span class="rc-short">Your voice goes to Google while you talk.</span> @if(\App\Services\AgentPro\EvaChats::on((int) $raMe->ra_shop_id)) Calls and typed chats are kept as text in your shop's own hosting. @else The words are not saved. @endif Please use made-up examples, not real customer details. @if(\App\Services\AgentPro\EvaHands::on($raMe)) Eva is told page and button names, and your selling prices with the model, repair or product they are for, not the rest of your records. @endif @if(\App\Services\AgentChat\RaAgentTyped::on($raMe)) What you type is read by Google's AI. Phone numbers, emails, IMEIs, postcodes and customer names we recognise are hidden from it first. @endif @if(\App\Services\AgentChat\RaAgentFiles::on((int) $raMe->ra_shop_id)) A file you add is kept encrypted for up to {{ (int) config('ra_agent_files.minutes') / 60 }} hours.@if(\App\Services\AgentChat\RaAgentTyped::on($raMe)) Google's AI may read the rows you ask about and the first rows of each sheet, with customer details we recognise hidden. @endif @endif</p>
</div></section>
<script type="application/json" id="ra-chat-boot">{!! json_encode($raBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>
@if(\App\Services\AgentPro\EvaHands::on($raMe) || \App\Services\AgentChat\RaAgentTyped::on($raMe)) <script src="{{ $raV('js/ra-eva-hands.js') }}" defer></script> @endif <script src="{{ $raV('js/ra-eva.js') }}" defer></script><script src="{{ $raV('js/ra-agent.js') }}" defer></script>
