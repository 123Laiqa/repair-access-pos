# Google Play listing: Repair Access Staff

The POS app for shop owners and staff. Not Super Admin, and not the SPT Trader app. Draft, 22 December 2026. Nothing has been uploaded.

## App
| Field | Value |
|---|---|
| App name (30 max) | Repair Access Staff |
| Package name | `uk.co.repairaccess.staff` (can never change after the first upload) |
| Version | 1.0.0 (the build number goes up by itself) |
| Type, price, category | App, free, Business |
| Ads | No |
| Support email | **Needed from the owner** (shown publicly) |
| Privacy policy | `https://pos.phonelabsburnley.co.uk/privacy` (see "Before it can go in") |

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
**App access:** sign-in needed. Google's reviewer needs a demo owner account in a sample shop, plus several unused recovery codes, because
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
| Location | Not today | Card readers | The card-reader library asks for the permission, but card payments are off. Change this answer to Yes when they are switched on |
| Sold, or shared for ads | No | | |

Encrypted while being sent: yes. Deletion: the shop owner removes staff accounts; a contact for deletion requests is needed in the privacy policy.
The app doesn't let anyone create an account.

## Before it can go in
1. **Upload key into GitHub** (owner, once). In cPanel's File Manager open the folder `ra-upload-key`. In GitHub, go to the repository's Settings > Secrets and
   variables > Actions, and add `ANDROID_KEYSTORE_BASE64` and `ANDROID_KEYSTORE_PASSWORD`, pasting the whole of the file with the same name into each.
   Never paste either one into a chat. Then run App builds again with `android_store` ticked.
2. **Privacy policy:** the live page still shows "To be added" for the company name, address, company number, ICO registration, email and phone. The owner
   fills these in under Super Admin > Company details. The page also needs the phone-app paragraph below.
3. **Demo account** for Google's reviewer.
4. **Account type:** a personal Play account opened after 13 November 2023 must first run a closed test with at least 12 testers for 14 days in a row
   ([Google](https://support.google.com/googleplay/android-developer/answer/14151465?hl=en)). Check this on the SPT Manchester account.

**Draft paragraph for the privacy policy** (needs the owner's okay)

> **Our phone app.** Repair Access Staff uses the same account as the POS website. We keep the name of each phone you sign in on, so that you can see it and sign
> it out. The camera is used only when you scan a barcode or take a stock photo. Bluetooth and location are used only to connect a printer or card reader, if your
> shop uses them; we don't track where you are.
