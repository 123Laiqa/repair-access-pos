<div class="actions" style="margin:0 0 14px">
<a class="btn {{ ($folder??'')==='inbox'?'':'light' }} small" href="{{ route('ra.email.folder',[$mb->id,'inbox']) }}">Inbox</a>
@if($mb->sent_folder)<a class="btn {{ ($folder??'')==='sent'?'':'light' }} small" href="{{ route('ra.email.folder',[$mb->id,'sent']) }}">Sent</a>@endif
@if($canSend ?? false)<a class="btn {{ ($folder??'')==='compose'?'':'light' }} small" href="{{ route('ra.email.compose',$mb->id) }}">Write email &amp; drafts</a>
@if(\App\Services\RaEmailManagement::enabled())<a class="btn {{ ($folder??'')==='drafts'?'':'light' }} small" href="{{ route('ra.email.drafts',$mb->id) }}">Drafts</a>@endif
@endif
</div>
