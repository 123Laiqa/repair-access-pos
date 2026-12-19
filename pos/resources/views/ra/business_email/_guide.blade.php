{{-- How to create and use a business email (owner request, 18 Dec 2026). Owner, 19 Dec call: never show server settings here. --}}
@php($gDomain = $domain ?? null)
<details class="card" data-email-guide @if($open ?? false) open @endif>
<summary><b>How to create and use your business email</b></summary>
<ol class="steps-list">
<li><b>Create the address.</b> Choose <i>Create email address</i>, type the first part (for example <code>pos</code>, <code>hello</code> or <code>bookings</code>) and pick your shop's domain. A good first address is <code>pos&#64;{{ $gDomain ?: 'yourshop.co.uk' }}</code>.</li>
<li><b>Save the password.</b> If the POS makes the password, it is shown once, straight after the address is made. You can change it later under <i>Settings &amp; staff</i>.</li>
<li><b>Use it in the POS.</b> The new address appears in Mailboxes, already connected. Open the inbox, send email, and choose which staff can read or send from it under <i>Settings &amp; staff</i>.</li>
</ol>
<p class="tiny">Repair Access never asks for your mailbox password by phone, chat or email.</p>
</details>
