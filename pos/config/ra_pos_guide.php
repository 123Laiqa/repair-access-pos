<?php

/**
 * Where every setting and connection of the POS is, in plain words (owner, 29 Dec 2026: "Eva should know not only the pages
 * but all the settings and connections into the POS"). One list for both: the typed chat answers from it, and Eva reads it
 * out in calls. route => [words people use, what is there and how, other names for the page]. A line is used only while the person can open the page.
 * Button and box names are the ones on the page. No figures, no shop's own records and no keys belong here.
 */
return [
    // The shop and the till
    'ra.branches' => ['add branch second shop address opening hours closed day', 'Add a branch, or change its address and opening hours.'],
    'ra.counter.settings' => ['preferred branch default booking optional field quick booking', 'Choose the preferred branch and the optional fields on quick booking, then "Save counter preferences".'],
    'ra.till-care' => ['screen lock timeout restocking fee add-on suggestion upsell till name add till', 'Set when the screen locks, the usual restocking fee, till names and add-on suggestions.'],
    'ra.payment-methods' => ['custom payment way to pay finance bank transfer', 'Add or hide the ways to pay shown at the till.'],
    'ra.tax.settings' => ['vat number registered rate tax', 'Set the VAT registration, VAT number and default rate, then "Save preferences".'],
    'ra.tax.branch.index' => ['vat for one branch different', 'Set VAT for one branch when it differs from the shop.'],
    'ra.hardware' => ['receipt printer paper size scanner label printer cash drawer test print sample', 'Set the receipt printer, scanner, label printer and cash drawer for each branch.', ['printer settings', 'printers']],
    'ra.displays.index' => ['pair customer screen signature tablet', 'Pair a second screen that customers sign on.'],
    'ra.sounds.shop' => ['sound noise beep alert', 'Choose which sounds the POS makes.'],
    'ra.notifications.settings' => ['bell alert notification', 'Choose what shows in the bell, then "Save settings".'],
    'ra.layouts' => ['change look screen layout menu design', 'Pick how the POS looks, then press "Use". No feature is switched off by a layout.'],
    'ra.appearance.index' => ['colour font logo dark brand look', 'Change the colours and font. "Match my logo" picks them from the logo.'],
    'ra.features.shop' => ['switch feature on off enable disable module plugin', 'Every feature with its "Turn on" and "Turn off" button. Search for it by name.'],
    'ra.shop_jobs' => ['automatic job reminder daily summary low stock alert late repair review request', 'Switch on the jobs Repair Agent does by itself, such as collection reminders and the daily summary.'],
    'ra.desktop.index' => ['windows computer app download install', 'Download the Windows app.'],

    // People and safety
    'ra.staff' => ['add staff employee user new login disable someone left first password', 'Press "Add employee". Someone who left is disabled or archived here.'],
    'ra.staff-roles' => ['permission custom role allow limit staff access', 'Make a role with only the pages that person needs.'],
    'ra.shop-rules' => ['who must use two-step deposit rule', 'Choose who else must use two-step sign-in, and the repair deposit to ask for.'],
    'ra.account.emails' => ['change my password change my email two-step authenticator recovery code security', 'Change your sign-in email or password, and see your two-step sign-in.', ['change password', 'my password', 'security settings', 'two step sign in']],
    'ra.account.devices' => ['sign out other computer', 'See where you are signed in, and sign out other devices.'],
    'ra.till_pin.edit' => ['six digit pin till code', 'Set or change your 6-digit till PIN.'],
    'ra.privacy_lock' => ['stop support seeing block access', 'Block access without deleting anything. Only support can reopen it.'],
    'ra.seller-id.settings' => ['how long keep seller id photo delete passport', 'Choose how long seller ID photos are kept.'],

    // Repairs
    'ra.fast_repair' => ['book in new repair walk-in customer drop off', 'Find the device and the repair, add the customer or press "Walk-in customer", then book it in.', ['repair booking', 'new repair', 'book in']],
    'ra.prices' => ['change repair price buy price sell price accessory', 'Pick the model, type a price and press Enter, then "Check and go live".', ['repair prices', 'buy prices', 'sell prices', 'accessory prices', 'price grid']],
    'ra.repair.settings' => ['repair method drop off collection postal on-site extra charge branch', 'Tick how repairs can come in at each branch and the extra charge, then "Save methods for this branch".', ['repair methods', 'repair booking settings']],
    'ra.tickets.statuses' => ['add rename repair stage status colour', 'Add, rename, colour or reorder the repair stages.'],
    'ra.repair_email.index' => ['repair update email customer status message', 'See and set the emails customers get when a repair moves on.'],
    'ra.diagnostics.index' => ['phonecheck test report file', 'Bring in a PhoneCheck file and attach it to the repair.'],
    'ra.packaging.index' => ['send packaging box to customer post', 'Requests for postal packaging, and their tracking.'],

    // Money and card machines
    'ra.terminals' => ['connect card machine card reader sumup worldpay stripe dojo square terminal pair', 'Press "Add a terminal", pick the make, type its keys yourself, then "Test connection".', ['card machines', 'card readers']],
    'ra.stripe.settings' => ['connect stripe online payment key pay link expiry how long', 'Save this shop\'s Stripe keys yourself, switch online payments on, and set how long payment links stay open.'],
    'ra.paypal' => ['connect paypal client id', 'Save the PayPal details yourself and tick "Offer PayPal on repair payment links".'],
    'ra.loyalty.settings' => ['points earn redeem reward', 'Set how points are earned and spent.'],
    'ra.staff-commissions.rules' => ['commission rate staff bonus', 'Set the commission rates for staff.'],
    'ra.accounting.index' => ['connect xero quickbooks sage bookkeeping', 'Connect the accounting software, so daily sales summaries go to it.'],

    // Delivery
    'ra.royal-mail.settings' => ['connect royal mail click drop integration key postage label', 'Paste the Click & Drop integration key yourself, then "Test connection and refresh services".'],
    'ra.dispatch-cutoffs.index' => ['order by time same day dispatch cut-off closed day holiday', 'Set the daily cut-off time and closed days for each branch.'],
    'ra.parcel2go' => ['courier price compare client id', 'Save the Parcel2Go details, then compare courier prices.'],
    'ra.shipstation' => ['tracking number api key', 'Save the ShipStation keys, so tracking numbers come onto web orders.'],

    // Messages and email
    'ra.live_chat.settings' => ['switch on live chat button website visitor chat reply automatic', 'Tick "Show the chat button on my websites". Under "Can Eva reply?" choose No, Ask me first, or by herself, then save. The same switch is in Website management, Site settings.', ['eva reply website chat', 'eva website chats', 'live chat settings', 'chat settings', 'live chat switch', 'website live chat']],
    'ra.sms' => ['text message credit fallback', 'Choose text or WhatsApp for updates, and see the credits left.'],
    'ra.whatsapp' => ['connect whatsapp business number', 'Press "Connect WhatsApp" and follow Meta\'s steps yourself.'],
    'ra.email.index' => ['read email inbox', 'Read and answer the shop\'s emails.'],
    'ra.email.new-address' => ['new mailbox info sales address', 'Make a new email address for the shop.'],
    'ra.email.auto-replies' => ['out of office holiday reply', 'Set automatic replies.'],
    'ra.email-designs.index' => ['receipt email look template', 'Pick how emails to customers look.'],

    // Website
    'ra.website.hub' => ['set up website start', 'Everything for the website starts here. "Set up your website" goes step by step.', ['my website', 'website']],
    'ra.website.themes' => ['change website design template look', 'Pick a design and press "Preview with my shop" before it goes live.'],
    'ra.website.settings.site' => ['website logo shop name terms privacy page contact reviews banner', 'Change the name, logo, contact details, terms and privacy links and the reviews banner, then "Save site settings".', ['site settings', 'website logo']],
    'ra.website.settings.branches' => ['booking slot visit time website opening hours booking email', 'Set each branch\'s opening hours, booking slots and the emails that get a copy of bookings.', ['booking slots', 'website opening hours']],
    'ra.website.settings.services' => ['collect and return customer post my device postal mail-in we come to you on-site home visit collection charge distance postcode switch on', 'Switch on By post, Collection or At your address, set the charges, then "Save services". The website shows the ones that are on.', ['services and charges', 'collect and return', 'post my device', 'website repair methods', 'collection charges', 'postal charges']],
    'ra.website.settings.payments' => ['take card payment online apple pay google pay klarna website', 'Switch card payments on the website on or off, and choose Apple Pay, Google Pay and the methods for each kind of order.'],
    'ra.website.fulfilment' => ['uk delivery website royal mail excluded postcode sell by post dispatch branch', 'Set delivery for website orders and which branch sends them, then "Save website settings".'],
    'ra.website.branch_repairs' => ['different repair price one branch website', 'Change website repairs or prices for chosen branches.'],
    'ra.website.repair-offers' => ['repair offer discount booking website original genuine', 'Set the offers shown while a customer books a repair on the website.', ['repair offers', 'booking offers']],
    'ra.website.sections' => ['hide section show menu website sell buy repair', 'Show or hide whole parts of the website.'],
    'ra.website.home-sections' => ['featured product website front page buy', 'Choose the products on the website\'s buy page.'],
    'ra.website.home-content' => ['website front page words banner', 'Change the words and banners on the website\'s front page.'],
    'ra.website.domains' => ['add domain website address', 'Add the shop\'s web address and choose its main branch.'],
    'ra.website.main_domain' => ['use own domain go live', 'Put the website on the shop\'s own web address.'],
    'ra.website.customer-emails' => ['website order confirmation email booking', 'Choose the confirmation emails website customers get.'],
    'ra.price-lists.index' => ['who can see price website public trade price list', 'Choose who sees which prices, and manage trade price lists.'],

    // Google, marketing and other connections
    'ra.google-drive' => ['connect google drive sheet spreadsheet sync', 'Press "Connect Google Drive" and sign in with Google yourself. Prices and reports then go to the shop\'s own sheets.'],
    'ra.google-connect' => ['connect google analytics search console google ads business profile', 'Press "Connect with Google" and sign in yourself.'],
    'ra.google-calendar' => ['connect calendar outlook microsoft booking', 'Connect a calendar, so repair bookings show in it.'],
    'ra.seo.index' => ['seo page sitemap town title', 'Switch on search pages and the sitemap, and set the town used in titles.'],
    'ra.aftercare.reviews' => ['google review request ask trustpilot', 'Set the review link and when customers are asked for a review.'],
    'ra.marketing' => ['connect facebook instagram tiktok social account', 'Social accounts are connected here. The owner signs in on Facebook or Instagram themselves.'],
    'ra.mailchimp' => ['connect mailchimp newsletter api key', 'Save the Mailchimp key and audience ID yourself.'],
    'ra.klaviyo' => ['connect klaviyo newsletter api key', 'Save the Klaviyo key and list ID yourself.'],
    'ra.aircall' => ['connect aircall caller phone system', 'Save the Aircall details, so the customer shows when they ring.'],
    'ra.woocommerce' => ['connect woocommerce wordpress', 'Save the store address and keys yourself, then "Sync now".'],
    'ra.integrations' => ['webhook zapier make api key own software', 'Add a webhook or create an API key for other software.'],
    'ra.device-checks' => ['imei check lost stolen blacklist finance', 'Check an IMEI before buying a device.'],
    'ra.move' => ['import from repairdesk old pos bring data', 'Bring customers, stock and repairs from another POS. Files are checked before anything is saved.'],

    // Eva and the plan
    'ra.agent.usage' => ['who can use eva staff minutes message share', 'Choose which staff can use Eva and how much.', ['eva settings', 'who can use what']],
    'ra.eva.alerts' => ['eva reminder notification sound', 'See Eva\'s reminders and choose how she alerts you.'],
    'ra.eva.notes' => ['eva remember forget memory', 'See what Eva remembers for this shop, and delete any of it.'],
    'ra.plan.index' => ['subscription card cancel plan pay monthly', 'See the plan, "Update card" or "Cancel plan".', ['my plan', 'my subscription', 'billing']],
];
