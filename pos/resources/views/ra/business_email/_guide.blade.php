{{-- How to create and use a business email (owner request, 18 Dec 2026). Plain steps; no passwords are shown here. --}}
@php($gDomain = $domain ?? null)
<details class="card" data-email-guide @if($open ?? false) open @endif>
<summary><b>How to create and use your business email</b></summary>
<ol class="steps-list">
<li><b>Create the address.</b> Choose <i>Create a new address</i>, type the first part (for example <code>pos</code>, <code>hello</code> or <code>bookings</code>) and pick your shop's domain. A good first address is <code>pos&#64;{{ $gDomain ?: 'yourshop.co.uk' }}</code>.</li>
<li><b>Save the password.</b> It is shown once, straight after the address is made. Keep it somewhere safe; you need it to use the mailbox on a phone or computer.</li>
<li><b>Use it in the POS.</b> The new address appears in Mailboxes, already connected. Open the inbox, send email, and choose which staff can read or send from it under <i>Settings &amp; staff</i>.</li>
<li><b>Use it on your phone or computer.</b> Add an email account in Mail, Outlook or Gmail with these settings:
<div class="table-wrap"><table><tbody>
<tr><td>Username</td><td>the full address, for example <code>pos&#64;{{ $gDomain ?: 'yourshop.co.uk' }}</code></td></tr>
<tr><td>Incoming (IMAP)</td><td><code>{{ config('ra_business_email.provision_mail_host') ?: 'mail.'.($gDomain ?: 'yourshop.co.uk') }}</code>, port 993, SSL/TLS</td></tr>
<tr><td>Outgoing (SMTP)</td><td><code>{{ config('ra_business_email.provision_mail_host') ?: 'mail.'.($gDomain ?: 'yourshop.co.uk') }}</code>, port 465, SSL/TLS, sign in required</td></tr>
</tbody></table></div></li>
<li><b>Already have an address?</b> Choose <i>Connect a mailbox</i> and enter its address, password and server settings from your email provider.</li>
</ol>
<p class="tiny">Repair Access never asks for your mailbox password by phone, chat or email.</p>
</details>
