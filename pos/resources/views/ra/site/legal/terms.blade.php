@extends('ra.site.layout')
@section('title','Terms of service')
@section('content')
@include('ra.site.legal._styles')
<section class="hero" style="padding-bottom:24px"><div class="wrap">
    <div class="eyebrow">Terms</div>
    <h1>Terms of service</h1>
    <p class="lead">These terms apply when a business signs up for and uses Repair Access, our point of sale and shop management service for repair shops, phone stores and trade suppliers.</p>
</div></section>
<section class="block" style="padding-top:0"><div class="wrap"><div class="card legal">
<p class="small">Last updated {{ $updated }}.</p>
@if($draft)<p class="co" role="note"><b>Draft, not live.</b> The words about logins and access levels are marked. A solicitor should check them before they go live.</p>@endif
<ol class="toc">
    <li><a href="#who">Who we are</a></li><li><a href="#agreement">This agreement</a></li><li><a href="#account">Your account</a></li>
    <li><a href="#trial">Free trial</a></li><li><a href="#payment">Subscription and payment</a></li><li><a href="#cancel">Cancelling</a></li>
    <li><a href="#extras">Websites, themes and domains</a></li><li><a href="#data">Your shop’s data</a></li><li><a href="#processing">Data processing terms</a></li>
    <li><a href="#use">Acceptable use</a></li><li><a href="#connections">Other services</a></li><li><a href="#ip">Ownership</a></li>
    <li><a href="#availability">Availability and support</a></li><li><a href="#suspension">Suspension and ending</a></li><li><a href="#confidential">Confidentiality</a></li>
    <li><a href="#liability">Liability</a></li><li><a href="#changes">Changes to these terms</a></li><li><a href="#general">General</a></li><li><a href="#law">Law</a></li>
</ol>

<h2 id="who">1. Who we are</h2>
<p>Repair Access is provided by the company below (“we”, “us”, “our”). In these terms “you” means the business that signs up, and anyone using Repair Access on its behalf.</p>
@include('ra.site.legal._company')

<h2 id="agreement">2. This agreement</h2>
<p>These terms, together with the price and dates shown to you when you sign up or order something, and our <a href="{{ route('ra.legal.privacy') }}">Privacy policy</a>, are the whole agreement between us. They start when you tick the box to accept them at sign-up.</p>
<p>Repair Access is for business use only. By signing up you confirm that you are acting for a business, not as a consumer, and that you are allowed to accept these terms for it.</p>

<h2 id="account">3. Your account</h2>
<ul>
    <li>Give us accurate details when you sign up and keep them up to date. We check new businesses before a shop opens and may ask for more information.</li>
    <li>Keep sign-in details safe. Give each member of staff their own login with the right role, and remove access when someone leaves.</li>
    <li>Owners and managers must use two-step sign-in.</li>
@if($supportWords)
    <li>@if($draft)<mark>@endif We record who has a login at your shop: their name, email address, branches and access level (owner, manager or staff). We use this to know who we are supporting, as section 13 explains. Please tell your staff that we hold it.@if($draft)</mark>@endif</li>
@endif
    <li>You are responsible for what is done under your account. Tell us straight away if you think someone has got into it.</li>
</ul>

<h2 id="trial">4. Free trial</h2>
<p>New shops get a free trial. The dates that apply to you are worked out on the day you sign up, shown to you before you accept, and saved with your account. We will not change dates you have accepted.</p>
<ul>
    <li>The first {{ $trialDays }} days are free.</li>
    <li>Cancel within the first {{ $noChargeDays }} days and you pay nothing. No payment is taken.</li>
    <li>If you have not cancelled by then, on day {{ $noChargeDays + 1 }} we collect {{ $price }} as an advance payment for your first paid period, days {{ $trialDays + 1 }} to {{ $trialDays + $periodDays }}. This payment is not for the trial.</li>
    <li>Cancel before your trial ends and we refund that advance payment in full.</li>
</ul>
<p>We ask for a payment card when you sign up so the service can carry on after the trial. Saving the card does not charge it.</p>

<h2 id="payment">5. Subscription and payment</h2>
<ul>
    <li>After the trial the Repair Access POS costs {{ $price }} for each {{ $periodDays }}-day period, per shop.</li>
    <li>We collect each payment {{ $leadDays }} days before the period it pays for starts, from the card saved on your account.</li>
    <li>If a payment fails we try again every {{ $retryDays }} days while it is still due, and tell you so you can update your card. If it stays unpaid we may limit your account until it is paid (see section 14).</li>
    <li>Prices are shown without VAT. If we are registered for VAT, we add VAT at the current rate and show it on your invoice.</li>
    <li>We give at least 35 days’ notice of a price rise. This covers subscription, marketing and commission prices. A new price applies from the first period that starts after the notice ends.</li>
    <li>If we have agreed in writing that you pay us another way, for example by invoice, that agreement replaces card collection for your shop.</li>
    <li>Any paid add-on shows its price before you buy it.</li>
</ul>

<h2 id="cancel">6. Cancelling</h2>
<ul>
    <li>You can cancel from Manage Subscriptions in your account, or by contacting us at the details in section 1.</li>
    <li>During the trial, cancelling takes effect straight away, with the refund or no charge described in section 4.</li>
    <li>After the trial, cancelling needs {{ $noticeDays }} days’ notice. The service carries on, and is paid for, until your notice ends.</li>
    <li>Before your account closes you can export your records. We then delete them as described in our <a href="{{ route('ra.legal.privacy') }}#keep">Privacy policy</a>.</li>
</ul>

<h2 id="extras">7. Websites, themes and domains</h2>
<ul>
    <li>A shop website is optional and is a one-off charge, separate from the POS subscription. The price is shown before you order, and we do not charge you just for choosing or previewing a theme.</li>
    <li>All website themes are currently standard themes and are included in the website charge. If we later offer premium themes, their extra price will be shown before you order.</li>
    <li>You are responsible for what you publish on your website, including prices, pictures and your own terms for your customers.</li>
    <li>A domain you buy through us is registered for the period shown at purchase and renews at the price shown to you before renewal. If you bring your own domain, it stays registered where it is, and you keep control of it and of your email.</li>
</ul>

<h2 id="data">8. Your shop’s data</h2>
<p>The customer, repair, sales and stock records your shop keeps in Repair Access belong to you. For the personal data in them you are the controller and we are your processor. You are responsible for having a lawful basis for the data you record and for telling your customers how you use it.</p>

<h2 id="processing">9. Data processing terms</h2>
<p>When we process personal data for you, we will:</p>
<ol>
    <li>process it only on your documented instructions, which are these terms and the settings you choose in Repair Access, unless the law requires otherwise (in which case we will tell you first if the law allows);</li>
    <li>make sure everyone who handles it is bound to keep it confidential;</li>
    <li>keep appropriate technical and organisational security measures in place, including access controls, encryption in transit, backups and logs of changes to stock and money;</li>
    <li>use other processors (such as our hosting and payment providers) only under written terms that give the same protection, tell you before we add or replace one, and stay responsible for them;</li>
    <li>transfer it outside the UK only with safeguards that UK data protection law accepts;</li>
    <li>help you answer your customers’ requests to use their rights, and help you meet your security, breach and impact-assessment duties;</li>
    <li>tell you without undue delay after we become aware of a personal data breach affecting your data;</li>
    <li>delete or return it when you leave, unless the law requires us to keep it; and</li>
    <li>give you the information you reasonably need to show these terms are met, and allow reasonable audits on notice.</li>
</ol>
<p>The data concerns your customers, staff and suppliers, and covers contact details, device details, repair and purchase history, and anything else you choose to record. We process it for as long as you use Repair Access, to provide the service to you.</p>

<h2 id="use">10. Acceptable use</h2>
<p>You must not use Repair Access to:</p>
<ul>
    <li>break the law, or record data you are not allowed to hold;</li>
    <li>buy or sell stolen or blocked devices;</li>
    <li>send marketing to people who have not agreed to receive it;</li>
    <li>try to reach another shop’s data, test our security without our written permission, or disrupt the service; or</li>
    <li>copy, resell or reverse engineer the service.</li>
</ul>

<h2 id="connections">11. Other services</h2>
<p>Card payments, card terminals, text messages, email, accounting, marketplaces, delivery and similar connections are provided by other companies under their own terms. They stay off until you switch them on. Their charges are yours, and we are not responsible for how those services work. When you switch one on, you tell us to send it the data it needs.</p>

<h2 id="ip">12. Ownership</h2>
<p>We own Repair Access and everything we provide with it. While your account is open you may use it for your business. You own your shop’s records and the content you add, and you allow us to use them only to provide the service to you. If you send us ideas or feedback, we may use them without owing you anything.</p>

<h2 id="availability">13. Availability and support</h2>
<p>We work to keep Repair Access available and your data backed up, but we cannot promise it will never be interrupted, for example during maintenance or a problem with a provider. We may improve or change features. If we remove something you rely on, we will tell you first. Support is available at the contact details in section 1.</p>
@if($supportWords)
<p>@if($draft)<mark>@endif When someone contacts us about your shop, we check our record of logins and access levels to see who they are. We discuss everything about a shop with its owner. We give other staff, including managers, limited help: with errors and with using the POS. We do not discuss payments, your plan or other people’s logins with them, unless they are your shop’s contact for payments, when we may discuss what is due. We do not discuss your account with anyone we do not recognise. Keep your staff’s logins and access levels up to date, because we rely on them.@if($draft)</mark>@endif</p>
@endif

<h2 id="suspension">14. Suspension and ending</h2>
<p>We may limit or suspend your account if a payment stays unpaid, if you seriously or repeatedly break these terms, or if we need to protect the service or other shops. We will tell you why and, where we reasonably can, give you a chance to put it right first. Either of us may end this agreement as described in section 6. We may end it with {{ $noticeDays }} days’ notice, or straight away if you seriously break these terms. When it ends you can export your records as described in section 6.</p>

<h2 id="confidential">15. Confidentiality</h2>
<p>Each of us will keep the other’s confidential information private and use it only for this agreement, unless the law requires otherwise.</p>

<h2 id="liability">16. Liability</h2>
<ul>
    <li>Nothing in these terms limits liability for death or personal injury caused by negligence, for fraud, or for anything else the law does not allow to be limited.</li>
    <li>Apart from that, neither of us is liable for loss of profit, revenue, business or goodwill, or for indirect loss.</li>
    <li>Our total liability to you in any 12 months is limited to the fees you paid us in those 12 months.</li>
    <li>You are responsible for checking your own figures, tax returns and records, and for keeping your own exports if you need them.</li>
</ul>

<h2 id="changes">17. Changes to these terms</h2>
<p>We may update these terms. We will post the new version here and email account holders at least 30 days before a change that affects them takes effect. If you do not agree, you can cancel before it takes effect. The price and dates you accepted at sign-up do not change because of an update to these terms, except as section 5 allows.</p>

<h2 id="general">18. General</h2>
<p>You may not transfer this agreement without our written agreement. We may transfer it to a business that takes over Repair Access, and will tell you if we do. Neither of us is responsible for delays caused by events outside our reasonable control. If part of these terms cannot be enforced, the rest still applies. Only you and we have rights under these terms. Notices to us go to the email in section 1, and notices to you go to the email on your account.</p>

<h2 id="law">19. Law</h2>
<p>These terms are governed by the law of England and Wales, and the courts of England and Wales deal with any dispute.</p>
</div></div></section>
@endsection
