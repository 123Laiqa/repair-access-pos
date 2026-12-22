@php($hubUser = auth()->user())
<div class="actions" style="margin:0 0 14px">
<a class="btn {{ ($hub??'')==='mailboxes'?'':'light' }} small" href="{{ route(\App\Services\RaPosMailbox::inboxFirst() ? 'ra.email.manage' : 'ra.email.index') }}">Mailboxes</a>
@if(\App\Services\RaEmailTemplates::canManage($hubUser))<a class="btn {{ ($hub??'')==='templates'?'':'light' }} small" href="{{ route('ra.email.templates') }}">Templates</a>@endif
@if(\App\Services\RaBusinessEmail::isOwner($hubUser))<a class="btn {{ ($hub??'')==='auto'?'':'light' }} small" href="{{ route('ra.email.auto-replies') }}">Auto-replies</a>@endif
<a class="btn {{ ($hub??'')==='signature'?'':'light' }} small" href="{{ route('ra.email.signature') }}">Signature</a>
@if(\App\Services\Email\RaEmailDesigns::enabled() && ($hubUser->ra_role ?? null) === 'owner')<a class="btn light small" href="{{ route('ra.email-designs.index') }}">Customer emails</a>@endif
</div>
