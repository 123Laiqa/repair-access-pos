@extends('ra.site.layout')
@section('title','Privacy policy')
@section('content')
@include('ra.site.legal._styles')
<section class="hero" style="padding-bottom:24px"><div class="wrap">
    <div class="eyebrow">Privacy policy</div>
    <h1>How we handle your data</h1>
    <p class="lead">This policy covers our sales website, the free trial sign-up{{ config('ra_mobile_staff.privacy_section') ? ', the Repair Access POS and its phone app' : ' and the Repair Access POS' }}, under UK data protection law (the UK GDPR and the Data Protection Act 2018).</p>
</div></section>
<section class="block" style="padding-top:0"><div class="wrap"><div class="card legal">
<p class="small">Last updated {{ $updated }}.</p>
@if($draft)<p class="co" role="note"><b>Draft, not live.</b> The words about logins and access levels are marked. A solicitor should check them before they go live.</p>@endif
<ol class="toc">
    <li><a href="#who">Who we are</a></li><li><a href="#roles">Two kinds of data</a></li><li><a href="#collect">What we collect</a></li>
    <li><a href="#use">Why we use it</a></li><li><a href="#cookies">Cookies</a></li><li><a href="#share">Who we share it with</a></li>
    <li><a href="#transfers">Outside the UK</a></li><li><a href="#keep">How long we keep it</a></li><li><a href="#security">Security</a></li>
    <li><a href="#rights">Your rights</a></li><li><a href="#changes">Changes</a></li>
</ol>

<h2 id="who">1. Who we are</h2>
<p>Repair Access is run by the company below (“we”, “us”). Contact us about your data using these details.</p>
@include('ra.site.legal._company')

<h2 id="roles">2. Two kinds of data</h2>
<p><b>Your account.</b> When a business signs up or its staff use Repair Access, we decide how the account details are used, so we are the controller for them. This policy explains that use.</p>
<p><b>A shop’s records.</b> The customers, repairs, sales and stock a shop records in the POS belong to the shop. The shop is the controller, and we process that data only to run the service for the shop, under our <a href="{{ route('ra.legal.terms') }}#processing">Terms</a>. If you are a customer of a shop, please contact the shop about your data.</p>

<h2 id="collect">3. What we collect</h2>
<ul>
    <li><b>Sign-up and account details:</b> your name, email, phone, shop name and address, business type, website domain, and company or VAT number if you give them.</li>
    <li><b>Checks on new businesses:</b> the details above, which we check to confirm a business is genuine before its shop opens.</li>
    <li><b>Sign-in and security records:</b> sign-in times, IP address, browser and device, two-step sign-in settings, and a record of changes to stock and money.</li>
@if($supportWords)
    <li>@if($draft)<mark>@endif<b>Who has a login at each shop:</b> the name, email addresses, shop, branches and access level (owner, manager or staff) of everyone with a login, and whether the login is still in use. This is copied to the customer system our support team uses. Passwords, sign-in codes and authenticator details are never copied there.@if($draft)</mark>@endif</li>
@endif
    <li><b>Billing details:</b> your plan, the trial terms you accepted, payments, refunds and invoices. Card payments are handled by our payment provider. We never see or store full card numbers.</li>
    <li><b>Messages:</b> support requests, demo bookings and other messages you send us.</li>
    <li><b>Usage information:</b> which features are switched on and error logs, used to keep the service working.</li>
</ul>

@php $appEva = config('ra_mobile_staff.privacy_section') && (config('ra_mobile_staff.app_eva') || config('ra_mobile_staff.android_eva_shops') !== '0'); @endphp
@if(config('ra_mobile_staff.privacy_section'))
<h3 id="phone-app">Our phone app</h3>
<p>Repair Access is provided by {{ $company['legal_name'] !== '' ? $company['legal_name'] : 'us' }}. It uses the same account as the POS website. When you use it we also handle:</p>
<ul>
    <li><b>The phones you sign in on:</b> the phone’s name, Android or iPhone, and when it was last used, so that you can see each phone and sign it out.</li>
    <li><b>Camera:</b> used only when you scan a barcode, take a stock photo or, if your shop uses this, take a picture of a seller and their ID when you buy a device. The pictures are saved to your shop’s records.</li>
    <li><b>Barcode reader:</b> on Android it is made by Google. It sends Google technical details about the phone and how the reader is working, but not what the camera sees.</li>
@if($appEva)
    <li><b>Microphone:</b> on Android, used only while you talk to Eva, the AI assistant: in a call you start, or while you hold the talk button. The phone asks you first. The call ends when you leave her page or the app. What you say goes to Google, as described below. Versions before 1.2.0 do not have Eva and do not use the microphone.</li>
@else
    <li><b>Microphone:</b> the app does not use it.</li>
@endif
    <li><b>Bluetooth and location:</b> the app does not use them. We do not track where you are.</li>
    <li><b>Alerts:</b> if your shop uses them and you allow them, an address that lets us send alerts to that phone.</li>
</ul>
<p>The app has no advertising. To close your account and delete your details, ask your shop’s owner or contact us using the details in section 1.</p>
@endif

<h3 id="eva">Eva and the microphone{{ $appEva ? '' : ' on the POS website' }}</h3>
<p><b>Talking to Eva.</b> @if($appEva)Eva, the AI assistant, is on the POS website and in our Android app. They use your microphone only while you talk to her,@else Eva, the AI assistant, is on the POS website and not in the phone app. The website uses your microphone only while you talk to her,@endif in a call you start or while you hold the talk button, or while you film a clip in the video maker{{ $appEva ? ' on the website' : '' }}. What you say to Eva goes to Google, whose Gemini service gives her a voice. Google also gets what Eva needs to help you, such as the names of pages and buttons, your role in the shop, your shop’s selling prices and what your shop has asked her to remember. If you ask about them, it also gets your reminders, and the website, username and email address of a sign-in you saved. Eva is never given your saved passwords.</p>
<p><b>What we keep.</b> What you type to Eva is kept with your account, and our support team can read it. What you say in a call is not saved as words, unless your shop’s calls are kept. If they are, the screen tells you, and the words are saved as text in a private folder for that shop.</p>
<p><b>Video maker.</b> If your shop films a clip, its picture and sound are saved for your shop. The first recording is deleted once the finished video is saved, or after a day.</p>

<h2 id="use">4. Why we use it</h2>
<ul>
    <li>To create and run your account and provide the POS (to perform our contract with you).</li>
    <li>To take payments, keep business and tax records and meet our other legal duties (legal obligation).</li>
    <li>To check new businesses, keep accounts and the service secure, and prevent fraud and misuse (our legitimate interests).</li>
@if($supportWords)
    <li>@if($draft)<mark>@endif To know who we are supporting. When someone contacts us, we check which shops they have a login at and their access level, so that we discuss a shop’s account only with the right people (our legitimate interests, and those of the shop).@if($draft)</mark>@endif</li>
@endif
    <li>To send service messages, such as sign-in codes, payment reminders and notice of changes (contract and legitimate interests).</li>
    <li>To send marketing emails, only if you agree. You can stop them at any time with the link in each email.</li>
</ul>
<p>We do not make decisions about you based only on automated processing that have legal or similarly significant effects. Where a sign-up does not pass our automatic checks, a person reviews it.</p>

<h2 id="cookies">5. Cookies</h2>
<p>Our sales website sets no cookies and runs no tracking or advertising code. The sign-up pages and the POS use only the cookies needed to make them work: one that keeps you signed in, and one that protects forms from being sent by another website. They are removed when you sign out or they expire. Because they are strictly necessary, we do not ask for consent to use them.</p>

<h2 id="share">6. Who we share it with</h2>
<p>We share personal data only as needed to run Repair Access:</p>
<ul>
    <li>our hosting provider, which stores the service and its backups;</li>
    <li>our payment provider, which handles card payments;</li>
    <li>our email provider, which delivers sign-in codes and service emails;</li>
    <li>Google, when you talk to Eva{{ $appEva ? '' : ' on the POS website' }}, so that she can hear you and answer;</li>
    <li>providers a shop chooses to switch on, such as text messages, card terminals, accounting or delivery, which receive the data needed when the shop uses them; and</li>
    <li>professional advisers, and authorities when the law requires it.</li>
</ul>
<p>We do not sell personal data. Contact us for the current list of our providers.</p>

<h2 id="transfers">7. Outside the UK</h2>
<p>Some providers may process data outside the UK. When they do, we use safeguards that UK law accepts, such as UK adequacy regulations or the UK International Data Transfer Agreement.</p>

<h2 id="keep">8. How long we keep it</h2>
<ul>
    <li>Account details: while the account is open, then deleted or anonymised.</li>
    <li>Billing and tax records: six years after the end of the financial year they relate to.</li>
    <li>Security and sign-in records: while the account is open.</li>
@if($supportWords)
    <li>@if($draft)<mark>@endif Our support team’s record of who has a login: while the login is in use, and for about 90 days after it is removed. We keep it for longer if that person is also one of our contacts for the shop, for example for payments.@if($draft)</mark>@endif</li>
@endif
    <li>Chats with Eva: typed chats have no set end date. You can ask us to delete them. If your shop’s chats and calls are also kept in its private folder, that copy stays in the shop’s own web hosting until it is deleted there.</li>
    <li>Pictures of sellers and their ID: two years, unless the shop chooses another time between three months and six years. They are then deleted automatically. A seller can ask the shop to delete them sooner.</li>
    <li>A shop’s records: while the shop uses Repair Access. A shop can export its records before it leaves; we then delete them, and remove them from backups as those backups are replaced.</li>
</ul>

<h2 id="security">9. Security</h2>
<p>Each shop has its own separate account. We use encrypted connections, role-based staff access, two-step sign-in for owners and managers, backups, and records of changes to stock and money. If a breach puts people at risk, we will tell those affected and the Information Commissioner’s Office as the law requires.</p>

<h2 id="rights">10. Your rights</h2>
<p>You can ask to see, correct or delete your personal data, to restrict or object to how we use it, and to receive a copy to take elsewhere. Where we rely on your consent, you can withdraw it at any time. Contact us using the details in section 1. We answer within one month. If you are unhappy with our answer you can complain to the Information Commissioner’s Office at <a href="https://ico.org.uk/make-a-complaint/">ico.org.uk</a>.</p>

<h2 id="changes">11. Changes</h2>
<p>We will post any change to this policy here, with a new date at the top, and tell account holders by email when it matters to them.</p>
</div></div></section>
@endsection
