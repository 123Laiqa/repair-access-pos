# Google Play listing: Repair Access Staff

The POS app for shop owners and staff. Not Super Admin, and not the SPT Trader app. Draft, 22 December 2026. Nothing has been uploaded.

## App
| Field | Value |
|---|---|
| App name (30 max) | Repair Access Staff |
| Package name | `uk.co.repairaccess.staff` (can never change after the first upload) |
| Version | 1.2.0, with Eva (1.1.0, build 60, is public without her; the build number goes up by itself) |
| Type, price, category | App, free, Business |
| Ads | No |
| Support email | The same one shown on SPT's current Play app (owner, 22 December; shown publicly) |
| Privacy policy | `https://sptmanchester.co.uk/privacy-policy/`, the same as SPT's current app (owner, 22 December; see "Before it can go in") |

**Short description** (80 max)

> Manage repairs and check stock from your phone. For Repair Access POS shops.

**Full description**

> Repair Access Staff puts your shop's POS in your pocket.
>
> • See today at a glance: open repairs, ready to collect, waiting for parts and low stock
> • Find a repair by ticket, device, IMEI or customer
> • Update a repair's status from the workbench
> • Look up stock by name or SKU, or scan the barcode with your camera
> • Take a stock photo and add it to the item (owners and managers)
> • Work at the right branch: staff only see the branches they belong to
> • See the phones signed in to your account and sign them out
>
> You need a Repair Access POS account and two-step sign-in. Your shop owner sets up staff accounts on the POS website.

Add sales, card payments, printing or alerts only once each is switched on for shops.

**Pictures:** icon 512 × 512, banner 1024 × 500 and phone screenshots, all made from our own mark and a sample shop.

## Answers for Google's forms
**App access:** sign-in needed. Google's reviewer gets a login for a sample shop, with one code that keeps working, because
two-step sign-in stays on. The owner types these into Play Console. Never put them in chat or in this repository.

**Content rating:** Utility/Productivity/Business. No to violence, sexual content, bad language, drugs, gambling, user chat and public sharing.
**Target age:** 18 and over. **News, health, government:** no. **Financial features:** none.

**Data safety**
| Data | Collected | Why | Notes |
|---|---|---|---|
| Name, email, user ID | Yes | Account, app functions, security | Needed |
| Photos | Yes, optional | App functions | Only stock photos the person takes |
| Other: repair status notes | Yes, optional | App functions | Typed by staff |
| Device name | Yes | Security | Shows in "Signed-in phones" |
| Location | Not today | Card readers | Card payments are off and the app does not ask for it. Change this answer to Yes when they are switched on |
| Sold, or shared for ads | No | | |

Encrypted while being sent: yes. Deletion: the shop owner removes staff accounts; a contact for deletion requests is needed in the privacy policy.
The app doesn't let anyone create an account.

## Before it can go in
The SPT Manchester Play account is a business account with a published app (owner, 22 December), so the 12-tester rule for new personal accounts doesn't apply.

**Decided by the owner, 22 December:** same terms, privacy policy and support email as SPT's current app.
Risk to settle first: that privacy page is about shop orders. It doesn't mention staff accounts, stock photos or signed-in phones, and Google
checks the page against the Data safety answers. Either SPT's page gets a short staff-app part, or the listing links to the POS privacy page, whose
"Our phone app" part is written but hidden (`RA_PRIVACY_PHONE_APP`).

**Waiting for the owner's yes:**
1. **Reviewer login:** release action `playreviewer` makes a separate sample shop and one manager login with one 10-digit code that keeps working for that login only, and saves them in the private
   folder `ra-play-review` on the owner's hosting. The owner pastes them into Play Console. `playreviewerclose` closes it after the review.

**Only the owner can do:**
1. **Signing key:** in cPanel's File Manager open the folder `ra-upload-key`. In GitHub, Settings > Secrets and variables > Actions, add `ANDROID_KEYSTORE_BASE64`
   and `ANDROID_KEYSTORE_PASSWORD`, each with the whole content of the file of the same name. Never paste them into a chat.
2. **Company details** in Super Admin > Company details (name, address, company number, ICO number, email, phone). The privacy page says "To be added" until then.

## Version 1.2.0 (30 Dec 2026): Eva and the microphone, Android

Owner's decision: Eva goes live in the Android app. The new version says on every request that it has her, and the POS shows her only to such a version, for the shops in
`RA_MOBILE_ANDROID_EVA_SHOPS`. Version 1.1.0 stays without her, so Google's answers for it stay true. New permissions: `RECORD_AUDIO` and `MODIFY_AUDIO_SETTINGS`.
Owners and managers get her; till staff and technicians don't. A look-only shop has her look only.

**Before it goes public, in Play Console:**
- **Data safety:** Audio > Voice or sound recordings: collected, optional, App functionality. Google (Gemini) gets the sound while the person talks to her, to answer them.
  Messages > Other in-app messages: collected, optional, App functionality (what is typed to her is kept with the account).
- **Description:** add the line below. **AI questions, where a form asks:** yes, an AI assistant; people can report what she says with "Report something Eva said" in her chat.
- **Privacy policy:** `/privacy` on the POS says this once the switch is on.

> • Talk to Eva, the AI assistant, by voice or by typing: ask her to find a page, explain a job or help with prices (owners and managers)

## First public version (30 Dec 2026): no Eva, no microphone, version 1.1.0

Owner's decision: the first public version is without Eva. `RA_MOBILE_APP_EVA` is off, so the POS gives the app no Eva button, AI view or
pages about her, and refuses their addresses. The web POS is not affected. The app no longer asks for the microphone, Bluetooth, location,
NFC or phone state (`mobile/staff/plugins/not-asked-for.js`), and the emulated phone check fails if one comes back.
The POS AI chat, the video maker, the Business Growth Centre, the Marketing Studio chat and Marketing designs are left out of the app too, whatever that switch says; they stay on the web POS.

Bringing her back needs a new build with the microphone, the Data safety form saying that voice is sent to Google while someone talks to her,
the privacy page's phone-app part, and a listing that says the app has an AI assistant. Switch `RA_MOBILE_APP_EVA` on only after that build is out.

**Privacy policy link (Play's User Data policy):** on the sign-in screen and under "My account and phones" (Account for till staff and technicians). It opens
`/privacy` in the phone's browser. The barcode camera uses Google's ML Kit library, which sends Google its own diagnostics: count it in the Data safety form.
