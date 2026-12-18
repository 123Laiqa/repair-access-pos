<div class="actions" style="margin:0 0 14px;display:flex;flex-wrap:wrap;gap:8px">
<a class="btn {{ ($folder??'')==='inbox'?'':'light' }} small" href="{{ route('ra.email.folder',[$mb->id,'inbox']) }}">Inbox</a>
@if($mb->sent_folder)<a class="btn {{ ($folder??'')==='sent'?'':'light' }} small" href="{{ route('ra.email.folder',[$mb->id,'sent']) }}">Sent</a>@endif
@if($canSend ?? false)<a class="btn {{ ($folder??'')==='compose'?'':'light' }} small" href="{{ route('ra.email.compose',$mb->id) }}">{{ \App\Services\RaPosMailbox::inboxFirst() ? 'Compose' : 'Write email & drafts' }}</a>
@if(\App\Services\RaEmailManagement::enabled())<a class="btn {{ ($folder??'')==='drafts'?'':'light' }} small" href="{{ route('ra.email.drafts',$mb->id) }}">Drafts</a>@endif
@endif
@if(\App\Services\RaPosMailbox::inboxFirst())<a class="btn light small" style="margin-left:auto" href="{{ route('ra.email.manage') }}">⚙ Settings</a>@endif
</div>
