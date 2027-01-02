#!/bin/bash
# Repair Access POS: release runner for cPanel Git deployment (.cpanel.yml calls this on every deploy).
#
# It does nothing unless ~/ra-release-control/action holds one action word, written just before the deploy:
#   status    read-only: PHP version, release revision, live pending migrations, caches, maintenance flag
#   rehearse  copy live code + a copy of the live database into ~/ra-rehearsal and a throwaway database,
#             upgrade it, smoke test, then roll the code back and smoke test again; deletes the copies after
#   release   fresh backup, pending-migration check, upgrade live, smoke test; rolls the code back on failure
#   cataloguecheck / catalogueload  count, or add, the full device list in the Super Admin catalogue (that table is copied first)
#   cataloguenames  read-only: the names in the Super Admin catalogue, into a private file in ~/backups
#   menulist  read-only shop/sidebar inventory and live on/off switches
#   starteron / starteroff  set RA_STARTER_MENUS in the live .env (copy kept), smoke test, restore on failure
#   switchesundo  put back the .env copy the last switches action kept (smoke tested, restored on failure)
#   sptcopy   apply the SPT copy preview the owner approved in words (reference in ~/ra-release-control/spt-copy)
#   whmcheck  read-only WHM connection check (which RA_WHM_* settings are present, account count; never values)
#   sptmatch  read-only: match the SPT shop's POS products to brand, device type and model (full list to ~/backups CSV)
#   sptfullcopy the whole POS database, saved files, the SPT shop's own rows and SPT's app records, verified (reads only)
#   sptbackup full restorable database backup before SPT catalogue work, verified, plus the SPT shop's catalogue row counts
#   sptsteps  read-only: SPT vs POS in the owner's order (brands, device types, models, products, stock and prices)
#   sptposmail / sptposmailapply  preview or ask for SPT's pos@<domain> mailbox (created on our hosting when provisioning is on)
#   posmailall / posmailallapply  preview, then ask for pos@<domain> for every approved shop (existing addresses untouched)
#   posmailreset  owner-approved (19 Dec call): reset the password of existing pos@ mailboxes and connect them to their POS,
#             only for the shop ids in the control file posmailreset-shops (one line, comma-separated); passwords never printed
#   mailsetpass   owner-approved: set SPT's pos@ to the password in control file mailsetpass-pw (deleted at once, never printed)
#   sptpricesopen owner (21 Dec): SPT websites show prices to everyone (switchable in Website settings)
#   mailsendtest  one test message from SPT's pos@ to itself, plus SPF/DKIM/DMARC records
#   bridgecheck read-only: bridged shop websites whose .htaccess does not yet forward shop-paid.php (Stripe return)
#   bridgepaid / bridgepaidundo  add shop-paid.php (or put the saved copy back) only for hosts in control file bridgepaid-hosts
#   aichatburnley owner-approved (22 Dec): POS AI feature chat worker for Phone Labs Burnley (shop 3) only; undo with switchesundo
#   crmaskaicheck read-only: can Ask AI be added to the live CRM?
#   crmaskai   owner-approved (22 Dec call): add Ask AI to the CRM and switch it on; backs up first, undoes itself on failure
#   crmaskaikey owner-approved (22 Dec call): save the Ask AI worker's fingerprint (a SHA-256, not a secret) from the control file crmaskai-fingerprint
#   uploadkey  make the Google Play upload key in ~/ra-upload-key (owner copies it to GitHub secrets); prints only the fingerprint
#   crmadsinvitecheck / crmadsinvite  read-only check, then invite one person to the CRM with the Google Ads setup role only
#   crmevacheck / crmeva  read-only check, then add the Train Eva page to the CRM; backs up first, undoes itself on failure
#   crmmobilecheck / crmmobile  read-only check, then add the CRM staff phone app's server part; backs up first, undoes itself on failure
#   crmaccesscheck / crmaccess / crmaccessset  read-only check, then add several emails, POS logins and "Who is contacting us?" to the CRM (all off), then set their switches from crm-access-set
#   chatcheck  read-only: who answers the Repair Agent chat and has the VPS worker collected anything (counts only)
#   chattest   as chatcheck, then two messages as the ZZ test shop only
#   chatanswercheck  a made-up how-to answer for the ZZ test shop through the live code; everything undone
#   freelicences / freelicencesapply  preview, then give, the free website licence to shops already on the hosting
#   testwebtheme / testwebthemeapply / testwebthemeundo  show the chosen theme on the listed testweb addresses; undo puts the old files back
#   testwebordercheck / testweborders  try a sample booking (undone) on the listed testweb addresses; let them take requests, or not
#   bookinghours read-only: opening hours saved per branch
#   testwebcheck read-only: which testweb addresses are answered by the POS, and which theme each shop chose
#   accountcheck read-only: mailbox/theme switches (yes/no), hosting accounts, and POS shops with website and licence
#   backuplist read-only: folders and files in our home and backups folders with size and date; deletes nothing
#   capacitycheck read-only: sizes and limits of our own hosting, before any move
#   livechatcheck / livechaton / livechatoff  see or switch website chat for the shop ids in control file live-chat-shops (Eva's choice untouched)
#   testshopcheck / testshopon / testshopoff  see, turn on, or turn off the newest features for the one test shop
#   evatest    asks Eva the sample questions in eva-questions.json and prints what she said
#   devicemarketpreview / devicemarketload  preview or load the approved buy and sell market prices, shown only; no shop's own price changes; devicemarketundo shows the earlier list again
#   marketpreview / marketload  preview or load the approved repair market prices as suggestions for every shop; no shop's own price changes; marketundo puts the earlier ones back
#   devicesheetcheck read-only: conditions and price counts the buy and sell price sheet finds in each shop
#   sitecopycheck   read-only: Phone Labs' old website against its POS prices; changes nothing on either side
#   pricesheetcheck read-only: what the repair price sheet shows Phone Labs and the test shop (counts only)
#   pricepagecheck tries the one price page on every shop's data in a transaction that is undone (counts only)
#   googlecheck read-only: are the Google sign-in app keys saved (yes/no only) and is Drive ready for shops
#   ownergrants / ownergrantsapply  preview or give what the owner approved in ~/ra-release-control/owner-grants
#   packcopies  pack older rollback copies into one verified archive each (the hosting limits the number of files)
#   salessite  put the current shop website price, or Free, on the public sales pages (needs RA_SALES_SITE_PRICE)
#   walletcheck read-only: does each shop's website take cards, and are Apple Pay and Google Pay on in its Stripe account
#   emaildesigncheck read-only: every email template rendered in every design for each shop (counts only, nothing sent)
#   formcheck read-only: which cPanel account holds the domain in control file formcheck-domain, and where its forms send
#   mailcheck read-only: why SPT's pos@ mailbox is or is not working (switches, domains, requests, hosting)
#   catdefaults / catdefaultsapply / catdefaultsundo  Series off for all shops, Brand first for SPT (preview, set, undo)
#   spttrade / spttradeapply / spttradeundo  preview, set or undo SPT Manchester as retail + trade (shows Invite a shop)
#   spttype / spttypeapply / spttypeundo  preview, make or undo the owner-approved move of SPT models to their SPT device type
#   sptcheck  read-only check of the SPT App dashboard pages against SPT (counts and field names only)
#   switches  set owner-approved RA_* switches listed in ~/ra-release-control/switches (NAME=value lines); only the names
#             and values in SWITCH_ALLOW are accepted, anything else stops the action with nothing changed
#   menuconvert / menurevert  move the shops in ~/ra-release-control/menu-shops onto the starter sidebar, or undo the last batch
# The action file is removed as soon as it is read, so a later deploy never repeats an action by accident.
# Output goes to ~/backups/ra-release-<time>-<action>.log. Secrets are never printed.
# Never touches: testweb, DNS, cron, mail, payments, other cPanel accounts.

set -u
umask 077
H=/home/phonelabs
CTL=$H/ra-release-control
L=$H/repair-access
ROOT=$H/ra-release-repo
R=$ROOT/pos
EXPECTED=$ROOT/deploy/cpanel/expected-pending-migrations.txt
SMOKE=$ROOT/deploy/cpanel/smoke.php

ACTION=$(tr -dc 'a-z' < "$CTL/action" 2>/dev/null)
rm -f "$CTL/action"
[ -z "$ACTION" ] && { echo "ra-release: no action requested"; exit 0; }

TS=$(date +%Y%m%d-%H%M%S)
mkdir -p "$H/backups" && chmod 700 "$H/backups"
LOG=$H/backups/ra-release-$TS-$ACTION.log
exec >"$LOG" 2>&1
echo "ACTION=$ACTION REV=$(git -C "$ROOT" rev-parse HEAD 2>/dev/null) START $(date -u '+%F %T') UTC"

PHP=""
for c in /usr/local/bin/php /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php /opt/cpanel/ea-php82/root/usr/bin/php; do
  if [ -x "$c" ] && "$c" -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'; then PHP=$c; break; fi
done
[ -z "$PHP" ] && { echo "FAIL: no PHP 8.2+ found"; exit 1; }
echo "PHP=$PHP $($PHP -r 'echo PHP_VERSION;')"

# Anchored ("/...") so they only match at the app root: an unanchored 'vendor/' also skipped public/js/vendor.
EXCL=(--exclude='/.env' --exclude='/storage/' --exclude='/vendor/' --exclude='/node_modules/' --exclude='/bootstrap/cache/' --exclude='/tests/')
# The web server serves ~/public_html, not the app's public/ folder; release copies new or changed static
# assets there too. public_html's own index.php and .htaccess point at the app and are never replaced.
PUB=$H/public_html
PUBEXCL=(--exclude='/index.php' --exclude='/.htaccess' --exclude='/storage' --exclude='/build/' --exclude='/hot' --exclude='/robots.txt' --exclude='/favicon.ico')
SMOKE_PAGES=("phonelabsburnley.co.uk|/" "pos.phonelabsburnley.co.uk|/login" "superadmin.phonelabsburnley.co.uk|/login"
  "pos.phonelabsburnley.co.uk|/pos" "superadmin.phonelabsburnley.co.uk|/admin")
NEW_PAGES=("superadmin.phonelabsburnley.co.uk|/admin/billing/paid-offline" "pos.phonelabsburnley.co.uk|/pos/help"
  "pos.phonelabsburnley.co.uk|/pos/labels")

# Switches the "switches" action may set, with the values allowed. Never payments, DNS, mailbox creation on hosting, cron,
# AI replies or stock. (Business Email only lets a shop connect and use mailboxes it already has.)
declare -A SWITCH_ALLOW=([RA_EVA_TABLES_SHOPS]='0|23|24|23,24' [RA_EVA_SHOP_TRIAL]='none|23:69:20:30:10:10' [RA_CLAUDE_CONNECTOR_SHOPS]='0|24' [RA_CONNECTOR_URL]='https://pos\.phonelabsburnley\.co\.uk' [RA_AI_VIEW_FIND_SHOPS]='0|44|all' [RA_CHECKOUT_CUSTOMERS_SHOPS]='0|44|all' [RA_PLAIN_LOGO_SHOPS]='0|50' [RA_CRM_LOGINS_SHOPS]='0|24|all' [RA_LEGAL_SUPPORT_ACCESS]='true|false' [RA_LEGAL_SUPPORT_ACCESS_DATE]='20[0-9]{2}-[0-9]{2}-[0-9]{2}' [RA_SOCIAL_LINKS_SHOPS]='0|all' [RA_BOOKING_RETRY_SHOPS]='0|3|all' [RA_PHONE_MATCH_SHOPS]='0|24|46,47,48|24,46,47,48' [RA_TEST_SAMPLE_STOCK_SHOPS]='0|43|26,27,31,39,42,43,44,45|all' [RA_REPAIR_EXTRAS_SHOPS]='0|24|all' [RA_EVA_EXPRESSIONS_SHOPS]='0|24|all' [RA_AGENT_FILES_SHOPS]='0|24|all' [RA_BANK_TRANSFER_WHILE_FREE]='true|false' [RA_BANK_TRANSFER_CRM]='true|false' [RA_BANK_TRANSFER_SHOPS]='0|24|all' [RA_AGENT_PRO_VOICE_LONG_SHOPS]='23,24|23|0' [RA_AGENT_TYPED_TRIAL_SHOPS]='0|24|all' [RA_EVA_SHOP_MINUTES]='none|44:200' [RA_PHONE_GRID_SHOPS]='0|24|46,47,48|24,46,47,48' [RA_PHONE_SIGNS_SHOPS]='0|24|46,47,48|24,46,47,48' [RA_EVA_PHONE_LAYOUT_SHOPS]='0|24|46,47,48|24,46,47,48' [RA_EVA_PHONE_CHANGES_SHOPS]='0|24|46,47,48|24,46,47,48' [RA_AGENT_TYPED_SHOPS]='0|24|44|24,44' [RA_MFA_SKIPS_ENABLED]='true|false' [RA_PLUGIN_CARDS_SHOPS]='0|24|all' [RA_STAFF_MAILBOXES]='true|false' [RA_MOBILE_TRADE_SHOPS]='0|24' [RA_MOBILE_APP_EVA]='true|false' [RA_MOBILE_ANDROID_EVA_SHOPS]='0|24|all' [RA_COLLECTION_WINDOWS_ENABLED]='true|false' [RA_COLLECTION_PAYMENT_ENABLED]='true|false' [RA_POSTCODE_LOCAL_ENABLED]='true|false' [RA_POSTCODE_LOCAL_SHOPS]='3|0|3,19|3,19,20|3,19,20,21|3,19,20,21,22|3,19,20,21,22,26|3,19,20,21,22,26,27|3,19,20,21,22,26,27,31|3,19,20,21,22,26,27,31,39|3,19,20,21,22,26,27,31,39,42|3,19,20,21,22,26,27,31,39,42,43' [RA_TRADE_SITE]='true|false' [RA_WEBSITE_REPAIR_MODES_ENABLED]='true|false' [RA_LIVE_CHAT_QUOTE_API_ENABLED]='true|false' [RA_PHONE_TRADE_SHOPS]='24|0' [RA_COMPUTER_SHOPS]='24|0' [RA_TIPS_SHOPS]='24|all|0' [RA_ACADEMY_SHOPS]='24|all|0' [RA_DOMAIN_ASK_SHOPS]='24|all|0' [RA_TRADE_JOIN_SHOPS]='24|all|0' [RA_VIDEO_STORE_SHOPS]='24|all|0' [RA_SEO_WORK_SHOPS]='24|all|0' [RA_SHOP_JOBS_SHOPS]='24|0|all' [RA_FACEBOOK_SELL_SHOPS]='24|0' [RA_MOBILE_READ_ONLY_SHOPS]='23|0' [RA_MOBILE_APP_PAGES_SHOPS]='24|23,24|all|0' [RA_MY_EMAIL_SHOPS]='24|0' [RA_WEBSITE_CHECKS_SHOPS]='24|all|0' [RA_EVA_WEB_SHOPS]='24|23,24|all|0' [RA_EVA_SHOP_NOTES_SHOPS]='24|23,24|all|0' [RA_EVA_KEEP_CHATS_SHOPS]='23|24|23,24|0' [RA_EVA_REMINDERS_SHOPS]='24|23,24|all|0' [RA_SOCIAL_SCREENS_SHOPS]='24|all|0' [RA_SHOPS_TO_WATCH]='true|false' [RA_SHUTDOWN_SHOPS]='24|all|0' [RA_LOGINS_SHOPS]='24|all|0' [RA_REPAIR_LAYOUTS_SHOPS]='24|all|0' [RA_PRICE_PAGE_SHOPS]='24|3,24|all|0' [RA_THEME_OWN_LOOK]='true|false' [RA_AGENT_PRO]='true|false' [RA_AGENT_PRO_VOICE_SHOPS]='24|3,24|all|0' [RA_VIDEO_MAKER_SHOPS]='24|3,24|all|0' [RA_AGENT_CHAT_SHOPS]='24|3,24|all|0' [RA_EVA_HANDS_SHOPS]='24|3,24|3,23,24|all|0' [RA_EVA_TRAINING]='true|false' [RA_MARKETING_SCREENS_SHOPS]='24|3,24|all|0' [RA_SITE_COPY_SHOPS]='24|3,24|all|0' [RA_SELLER_ID_SHOPS]='24|3,24|all|0' [RA_REPAIR_PRICE_SHEET_SHOPS]='24|3,24|all|0' [RA_ACCESSORY_PRICE_SHEET_SHOPS]='24|3,24|all|0' [RA_ACCESSORY_TYPES_SHOPS]='0|24|all' [RA_DEVICE_PRICE_SHEET_SHOPS]='24|3,24|all|0' [RA_THEME_LAYOUT_DESIGNS]='true|false' [RA_THEME_SELF_GOLIVE]='true|false' [RA_WEBSITE_THEME_FIRST]='true|false' [RA_PAGE_HELP]='true|false' [RA_SHOP_MOVE_AGENT]='true|false' [RA_PRIVACY_PHONE_APP]='true|false' [RA_SHOP_MOVE]='true|false' [RA_SWITCH_IMPORT]='true|false' [RA_BROWSER_ASSIST]='true|false' [RA_LAYOUT_THEMES]='true|false' [RA_SIMPLE_CHECKOUT]='true|false' [RA_PLUGINS_PAGE]='true|false' [RA_KEEP_FREE]='true|false' [RA_TRADE_CREDIT]='true|false' [RA_PLATFORM_ACCOUNTS]='true|false' [RA_RESELL]='true|false' [RA_DIRECT_DEBIT]='true|false' [RA_DD_COLLECTIONS]='true|false' [RA_DD_PERKS]='true|false' [RA_TRADE_COMMISSION]='true|false' [RA_WHATSAPP_SHOP_NUMBERS]='true|false' [RA_MOBILE_PUSH]='true|false' [RA_MOBILE_OFFLINE_SALES]='true|false' [RA_CUSTOMER_NUMBERS]='true|false' [RA_MARKETING_OPTIN]='true|false' [RA_WHATSAPP_PROMOS]='true|false' [RA_WHATSAPP_COEXISTENCE]='true|false' [RA_MOBILE_PRINTING]='true|false' [RA_DESKTOP_PRINTING]='true|false' [RA_GOOGLE_DRIVE]='true|false' [RA_IMAGE_STORAGE]='true|false' [RA_TRADE_INVITES_ENABLED]='true|false' [RA_THEMES_ENABLED]='true|false' [RA_THEME_GATEWAY]='off' [RA_LIVE_CHAT_ENABLED]='true|false' [RA_LIVE_CHAT_TEST_ADDRESSES_ONLY]='true|false'
  [RA_MOBILE_BOOTH_TESTWEB]='true|false' [RA_WORKING_TESTWEB_CHECKOUT]='true|false'
  [RA_PHONELABS_SELL_KEY_REVIEW]='true|false'
  [RA_BUY_SELL_SHOPS]='0|[1-9][0-9]{0,5}(,[1-9][0-9]{0,5}){0,30}'
  [RA_PHONELABS_EXCHANGE_ENABLED]='true|false' [RA_PHONELABS_EXCHANGE_RECONCILE]='true|false'
  [RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT]='acct_[A-Za-z0-9]+|off'
  [RA_STRIPE_CHECKOUT_ENABLED]='true|false' [RA_STRIPE_MODE]='test|live' [RA_STRIPE_LIVE_PAYMENTS_ENABLED]='true|false' [RA_STRIPE_WEBSITE_CHECKOUT]='true|false' [RA_STRIPE_WEBSITE_WALLETS]='true|false' [RA_SALES_SITE_PRICE]='true|false'
  [RA_SUPPORT_CHAT_ENABLED]='true|false' [RA_THEME_PAGES_ON_PORTAL_HOSTS]='true|false' [RA_BUSINESS_EMAIL_ENABLED]='true|false'
  [RA_EMAIL_MANAGEMENT_ENABLED]='true|false' [RA_CLEAR_TEST_DATA]='true|false' [RA_MOBILE_FULL_APP]='true|false' [RA_MOBILE_FULL_APP_PRACTICE_ONLY]='true|false' [RA_SPT_DASHBOARD_ENABLED]='true|false' [RA_SPT_WRITES_ENABLED]='true|false'
  [RA_SPT_DASHBOARD_SHOP_IDS]='[0-9]{1,6}' [RA_SPT_SAMPLE_SHOP_IDS]='24|0' [RA_SPT_SYNC_ENABLED]='true|false' [RA_SPT_PART_VIEWS_ENABLED]='true|false' [RA_SPT_SITE_SWITCH_ENABLED]='true|false' [RA_SPT_SYNC_APP_PRICES]='true|false'
  [RA_TRADE_TRACKING_ENABLED]='true|false' [RA_ACCESSORIES_THEME_ENABLED]='true|false' [RA_TRIAL_START_ON_DELIVERY]='true|false'
  [RA_EMAIL_PROVISIONING_ENABLED]='true|false' [RA_EMAIL_PROVISION_DRIVER]='whm|manual'
  [RA_EMAIL_INBOX_FIRST]='true|false' [RA_EMAIL_DEFAULT_POS_MAILBOX]='true|false' [RA_WEBSITE_ENQUIRIES_TO_MAILBOX]='true|false'
  [RA_MARKETING_CHANNEL_CARDS]='true|false' [RA_MARKETING_PLANS_ENABLED]='true|false' [RA_MARKETING_STUDIO_CHAT]='true|false' [RA_MARKETING_GOOGLE_ADS_SAMPLE]='true|false' [RA_INVITE_BUTTONS]='true|false' [RA_WALLET_ENABLED]='true|false' [RA_FEATURES_CATALOGUE]='true|false' [RA_ADD_CARD_STEP]='true|false' [RA_EMAIL_DESIGNS]='true|false' [RA_EMAIL_DESIGNS_SENDING]='true|false' [RA_EMAIL_TEMPLATE_DESIGNS]='true|false' [RA_EMAIL_TEMPLATE_DESIGNS_SENDING]='true|false' [RA_WOOCOMMERCE_ORDERS]='true|false' [RA_SQUARE_TERMINAL]='true|false' [RA_PAYPAL]='true|false' [RA_MAILCHIMP]='true|false' [RA_CALENDAR_TWO_WAY]='true|false' [RA_MICROSOFT_CALENDAR]='true|false' [RA_SHIPSTATION]='true|false' [RA_KLARNA]='true|false' [RA_CLEARPAY]='true|false' [RA_KLAVIYO]='true|false' [RA_TRUSTPILOT]='true|false' [RA_AIRCALL]='true|false' [RA_PARCEL2GO]='true|false' [RA_WOOCOMMERCE]='true|false' [RA_STRIPE_TERMINAL]='true|false'
  [RA_REPAIR_PRICE_GRID_ENABLED]='true|false' [RA_STOCK_WIZARD_ENABLED]='true|false'
  [RA_TRADE_WEBSITE_ENABLED]='true|false' [RA_TRADE_ACCOUNTS_ENABLED]='true|false' [RA_TRADE_PARTS_SECTION_ENABLED]='true|false' [RA_TRADE_WEBSITE_BULK_ENABLED]='true|false'
  [RA_SEO_SERVICE_PAGES_ENABLED]='true|false' [RA_INTEGRATIONS_DIRECTORY]='true|false'
  [RA_GOOGLE_ADS_ENABLED]='true|false' [RA_GOOGLE_ADS_CAMPAIGNS]='true|false' [RA_GOOGLE_ADS_PROVIDER]='fake|google' [RA_GOOGLE_CONNECT]='true|false' [RA_GOOGLE_INSIGHTS]='true|false'
  [RA_MARKETPLACE_SHOPIFY]='true|false' [RA_BUSINESS_LISTINGS]='true|false' [RA_CUSTOMER_SERVICES_ONE_ENTRY]='true|false' [RA_DELIVERY_METHODS_HUB]='true|false' [RA_GIVEAWAYS]='true|false' [RA_HELP_GUIDES]='true|false' [RA_NOTIFICATION_PANEL]='true|false' [RA_REFERENCE_PRICES_ENABLED]='true|false' [RA_REFURB]='true|false' [RA_REPAIR_PASSCODES]='true|false' [RA_REPAIR_PHOTOS]='true|false' [RA_REPAIR_WAIVERS]='true|false' [RA_REVIEW_REQUESTS]='true|false' [RA_SHOP_API_KEYS]='true|false' [RA_STOCKTAKE]='true|false' [RA_SUPPLIER_CATALOGUE]='true|false' [RA_SWITCH_IMPORT]='true|false' [RA_PRICE_GRID_ENABLED]='true|false' [RA_BOOKING_COPY_EMAILS]='true|false' [RA_NEWSLETTER_SEND_ENABLED]='true|false' [RA_BROWSER_ASSIST]='true|false' [RA_BROWSER_ASSIST_SHOPS]='true|false' [RA_RESEARCH_TOOLS]='true|false')

envget() { grep -E "^$1=" "$2" | tail -1 | cut -d= -f2- | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"; }
# A new line is always started first: a .env saved without a final newline would otherwise get the setting glued onto its last line.
setenv() { if grep -qE "^$1=" "$3"; then sed -i "s|^$1=.*|$1=$2|" "$3"; else [ -s "$3" ] && [ -n "$(tail -c1 "$3")" ] && echo >> "$3"; echo "$1=$2" >> "$3"; fi; }
mycnf() { # $1=env file, $2=cnf path
  printf '[client]\nuser=%s\npassword=%s\nhost=%s\n' "$(envget DB_USERNAME "$1")" "$(envget DB_PASSWORD "$1")" "$(envget DB_HOST "$1" | sed 's/^$/localhost/')" > "$2"
}
pending() { # $1=app dir, $2=optional migrations folder (defaults to the app's own); lists migrations not yet run
  if [ -n "${2:-}" ]; then (cd "$1" && "$PHP" artisan migrate:status --no-ansi --realpath --path="$2" 2>&1)
  else (cd "$1" && "$PHP" artisan migrate:status --no-ansi 2>&1); fi | awk '/Pending/ {print $1}' | sort; }
same_as_expected() { sort "$EXPECTED" > "$H/.ra-exp"; diff "$1" "$H/.ra-exp" >/dev/null; local rc=$?; rm -f "$H/.ra-exp"; return $rc; }
smoke() { # $1=app dir, rest=pages; prints statuses, returns 1 on any 5xx or exception
  local out; out=$("$PHP" "$SMOKE" "$@" 2>&1); echo "$out" | sed 's/^/  smoke: /'
  ! echo "$out" | grep -qE '^(5[0-9][0-9]|EXC) '
}
caches() { ls "$1/bootstrap/cache/" 2>/dev/null | grep -E '^(config|routes-v7|events)\.php$' | tr '\n' ' '; }
recache() { # $1=app dir, $2=list of cache files that existed before
  (cd "$1" && "$PHP" artisan optimize:clear --no-ansi >/dev/null 2>&1)
  case " $2 " in *" config.php "*) (cd "$1" && "$PHP" artisan config:cache --no-ansi);; esac
  case " $2 " in *" routes-v7.php "*) (cd "$1" && "$PHP" artisan route:cache --no-ansi);; esac
  case " $2 " in *" events.php "*) (cd "$1" && "$PHP" artisan event:cache --no-ansi);; esac
}
ai_require() { # keep the live-only Ollama agent routes loaded
  grep -q "ra_ai_agents.php" "$1/routes/web.php" && echo "ai_agents require present" || {
    sed -i "0,\|require __DIR__.'/repair_access.php';|s||require __DIR__.'/repair_access.php';\nrequire __DIR__.'/ra_ai_agents.php';|" "$1/routes/web.php"
    echo "ai_agents require reinserted"; }
}

# Older rollback copies (~/ra-prerelease-<time>, made by "release" below) are packed into one archive each, because the
# hosting limits the number of files. A loose copy goes only after its archive compares equal; the newest 5 stay loose.
# To use a packed one: tar -xzf ~/backups/prerelease/<name>.tar.gz -C ~
pack_copies() {
  local d n t done=0 dest="$H/backups/prerelease"
  mkdir -p "$dest" && chmod 700 "$dest" || return 1
  for d in $(ls -1 "$H" | grep -E '^ra-prerelease-[0-9]{8}-[0-9]{6}$' | sort | head -n -5); do
    [ "$done" -ge "$1" ] && break
    for n in "$d" "$d-public"; do
      [ -d "$H/$n" ] && [ ! -L "$H/$n" ] || continue
      t=$dest/$n.tar.gz
      (umask 077; tar -czf "$t.part" -C "$H" "$n") && tar -dzf "$t.part" -C "$H" >/dev/null && mv "$t.part" "$t" \
        || { rm -f "$t.part"; echo "NOT PACKED (copy kept): $n"; continue; }
      rm -rf "${H:?}/$n"; done=$((done+1))
    done
  done
  echo "rollback copies: packed $done now, $(ls -1 "$H" | grep -cE '^ra-prerelease-[0-9]{8}-[0-9]{6}$') loose, $(ls -1 "$dest" | grep -c 'tar.gz$') archives ($(du -sh "$dest" | cut -f1))"
}

case "$ACTION" in
status)
  echo "live caches: $(caches "$L")"
  [ -f "$L/storage/framework/down" ] && echo "live maintenance: ON" || echo "live maintenance: off"
  crontab -l 2>/dev/null | grep -q "schedule:run" && echo "scheduler cron: yes" || echo "scheduler cron: no (scheduled jobs do not run by themselves)"
  echo "live pending against live's own migrations: $(pending "$L" | wc -l)"
  pending "$L" "$R/database/migrations" > "$H/.ra-pend"
  echo "live database: release migrations not yet run ($(wc -l < "$H/.ra-pend")):"; sed 's/^/  /' "$H/.ra-pend"
  same_as_expected "$H/.ra-pend" && echo "PENDING_MATCHES_EXPECTED=yes" || echo "PENDING_MATCHES_EXPECTED=NO"; rm -f "$H/.ra-pend"
  # Read-only: columns other than updated_at that the server rewrites on every row update
  # (MariaDB gives the first NOT NULL TIMESTAMP "ON UPDATE CURRENT_TIMESTAMP" when explicit_defaults_for_timestamp is off).
  mycnf "$L/.env" "$H/.rarel.cnf"
  echo "explicit_defaults_for_timestamp: $(mysql --defaults-extra-file="$H/.rarel.cnf" -N -e 'SELECT @@explicit_defaults_for_timestamp')"
  echo "auto-updating timestamp columns (not updated_at):"
  mysql --defaults-extra-file="$H/.rarel.cnf" -N -e "SELECT CONCAT('  ',TABLE_NAME,'.',COLUMN_NAME) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA='$(envget DB_DATABASE "$L/.env")' AND LOWER(EXTRA) LIKE '%on update%' AND COLUMN_NAME<>'updated_at' ORDER BY 1"
  rm -f "$H/.rarel.cnf"
  ;;

rehearse)
  W=$H/ra-rehearsal; DBN=phonelabs_rareh; DBU=phonelabs_rareh
  cleanup() {
    rm -rf "$W"; uapi --output=json Mysql delete_database name=$DBN >/dev/null 2>&1; uapi --output=json Mysql delete_user name=$DBU >/dev/null 2>&1
    rm -f "$H/.rareh-live.cnf" "$H/.rareh-copy.cnf"; echo "rehearsal copies deleted"
  }
  cleanup
  echo "== copy live code to $W"
  mkdir -p "$W"
  rsync -a --exclude='storage/logs/*' --exclude='storage/framework/sessions/*' --exclude='storage/framework/cache/data/*' \
    --exclude='storage/framework/views/*' --exclude='storage/app/*' --exclude='bootstrap/cache/*.php' --exclude='tests/' "$L/" "$W/"
  mkdir -p "$W/storage/app/public" "$W/storage/framework/cache/data" "$W/storage/framework/sessions" "$W/storage/framework/views" "$W/storage/logs"
  echo "== throwaway database"
  PW=$(openssl rand -hex 20)
  uapi --output=json Mysql create_database name=$DBN | grep -o '"status":[01]'
  uapi --output=json Mysql create_user name=$DBU password="$PW" | grep -o '"status":[01]'
  uapi --output=json Mysql set_privileges_on_database user=$DBU database=$DBN privileges='ALL PRIVILEGES' | grep -o '"status":[01]'
  mycnf "$L/.env" "$H/.rareh-live.cnf"
  printf '[client]\nuser=%s\npassword=%s\nhost=localhost\n' "$DBU" "$PW" > "$H/.rareh-copy.cnf"
  LIVEDB=$(envget DB_DATABASE "$L/.env")
  # The live triggers name their owner (DEFINER); a copy may not recreate that owner, so it is left out and the
  # triggers are created under the copy's own user instead.
  mysqldump --defaults-extra-file="$H/.rareh-live.cnf" --single-transaction --quick --no-tablespaces --routines "$LIVEDB" \
    | sed -E 's#/\*!50017 DEFINER=[^*]*\*/##g; s#DEFINER=`[^`]*`@`[^`]*`##g' \
    | mysql --defaults-extra-file="$H/.rareh-copy.cnf" "$DBN"
  CP="${PIPESTATUS[0]}/${PIPESTATUS[2]}"
  LIVE_T=$(mysql --defaults-extra-file="$H/.rareh-live.cnf" -N -e 'show tables' "$LIVEDB" | wc -l)
  COPY_T=$(mysql --defaults-extra-file="$H/.rareh-copy.cnf" -N -e 'show tables' $DBN | wc -l)
  echo "copy rc=$CP tables live=$LIVE_T copy=$COPY_T"
  OK=1; [ "$CP" = "0/0" ] && [ "$LIVE_T" = "$COPY_T" ] || { echo "FAIL: database copy incomplete"; OK=0; }
  echo "== isolate the copy (database, mail, queue, cache, outside services)"
  E=$W/.env
  setenv DB_DATABASE $DBN "$E"; setenv DB_USERNAME $DBU "$E"; setenv DB_PASSWORD "$PW" "$E"; setenv DB_HOST localhost "$E"
  setenv MAIL_MAILER log "$E"; setenv QUEUE_CONNECTION sync "$E"; setenv CACHE_STORE file "$E"; setenv CACHE_DRIVER file "$E"; setenv SESSION_DRIVER file "$E"
  sed -i -E 's/^((STRIPE|WHM|CPANEL|SUMUP|DOJO|ENOM|OPENAI|OLLAMA|ANTHROPIC|TWILIO|META|WHATSAPP|ZAPIER|ROYAL_MAIL|XERO|QUICKBOOKS|AWS|MAILGUN|POSTMARK|RESEND|GOOGLE|PAYPAL|EBAY|SHOPIFY|AMAZON|ETSY|BACKMARKET|MAIL_PASSWORD)[A-Z0-9_]*)=.*/\1=/' "$E"
  sed -i -E 's/^(RA_[A-Z0-9_]*(TOKEN|SECRET|PASSWORD|API_KEY))=.*/\1=/' "$E"
  (cd "$W" && "$PHP" artisan optimize:clear --no-ansi >/dev/null)
  echo "== 1. old code on the copy"; smoke "$W" "${SMOKE_PAGES[@]}" && echo "STEP1=ok" || { echo "STEP1=FAIL"; OK=0; }
  pending "$W" "$R/database/migrations" > "$H/.rareh-pending"; echo "release migrations not yet run on the copy: $(wc -l < "$H/.rareh-pending")"
  sort "$EXPECTED" > "$H/.rareh-exp"; EXTRA=$(comm -23 "$H/.rareh-pending" "$H/.rareh-exp"); rm -f "$H/.rareh-exp"
  [ -z "$EXTRA" ] && echo "PENDING_WITHIN_EXPECTED=yes" || { echo "PENDING_WITHIN_EXPECTED=NO: $EXTRA"; OK=0; }
  rm -f "$H/.rareh-pending"
  echo "== 2. upgrade the copy"
  rsync -a "${EXCL[@]}" "$R/" "$W/"; ai_require "$W"
  (cd "$W" && "$PHP" artisan migrate --force --no-ansi); MIG=$?; echo "MIGRATE_EXIT=$MIG"; [ "$MIG" = 0 ] || OK=0
  LEFT=$(pending "$W" | wc -l); echo "pending after: $LEFT"; [ "$LEFT" = 0 ] || OK=0
  (cd "$W" && "$PHP" artisan route:cache --no-ansi && "$PHP" artisan route:clear --no-ansi >/dev/null) && echo "ROUTE_CACHE=ok" || { echo "ROUTE_CACHE=FAIL"; OK=0; }
  smoke "$W" "${SMOKE_PAGES[@]}" "${NEW_PAGES[@]}" && echo "STEP2=ok" || { echo "STEP2=FAIL"; OK=0; }
  # Information only, never a reason to pass or fail: how many of the approved accessory suggestions each shop shows without and with the new
  # types. On this copy, rolled back there; shop numbers and counts, no names. Skipped when the list is not on the server.
  if [ -f "$CTL/market-accessory-prices-20261226.csv" ]; then echo "== accessory suggestions on the copy, before and after RA_ACCESSORY_TYPES_SHOPS"
    timeout 600 "$PHP" -d memory_limit=768M "$ROOT/deploy/cpanel/accessory-market-prices.php" "$W" "$CTL/market-accessory-prices-20261226.csv" count 2>&1 | tail -60; fi
  echo "== 3. roll the code back, keep the upgraded database"
  rsync -a --delete "${EXCL[@]}" "$L/" "$W/"
  (cd "$W" && "$PHP" artisan optimize:clear --no-ansi >/dev/null)
  smoke "$W" "${SMOKE_PAGES[@]}" && echo "STEP3=ok" || { echo "STEP3=FAIL"; OK=0; }
  cleanup
  if [ "$OK" = 1 ]; then echo "REHEARSAL=PASS"; git -C "$ROOT" rev-parse HEAD > "$CTL/rehearsed-rev"; else echo "REHEARSAL=FAIL"; rm -f "$CTL/rehearsed-rev"; fi
  ;;

release)
  PRE=$H/ra-prerelease-$TS
  [ "$(cat "$CTL/rehearsed-rev" 2>/dev/null)" = "$(git -C "$ROOT" rev-parse HEAD)" ] \
    || { echo "FAIL: this revision has no passing rehearsal; nothing changed"; exit 1; }
  echo "== backup"
  mycnf "$L/.env" "$H/.rarel.cnf"
  mysqldump --defaults-extra-file="$H/.rarel.cnf" --single-transaction --quick --no-tablespaces --routines "$(envget DB_DATABASE "$L/.env")" \
    | gzip > "$H/backups/pos-db-$TS.sql.gz"; DUMP_RC=${PIPESTATUS[0]}; rm -f "$H/.rarel.cnf"
  gzip -t "$H/backups/pos-db-$TS.sql.gz" && [ "$DUMP_RC" = 0 ] && [ "$(zcat "$H/backups/pos-db-$TS.sql.gz" | grep -c 'CREATE TABLE')" -gt 50 ] \
    || { echo "FAIL: database backup did not verify (rc=$DUMP_RC); nothing changed"; exit 1; }
  echo "db backup ok: $(du -h "$H/backups/pos-db-$TS.sql.gz" | cut -f1), $(zcat "$H/backups/pos-db-$TS.sql.gz" | grep -c 'CREATE TABLE') tables"
  rsync -a --exclude='/storage/' --exclude='/vendor/' --exclude='/node_modules/' "$L/" "$PRE/" && echo "code copy ok: $PRE" \
    || { echo "FAIL: code copy failed; nothing changed"; exit 1; }
  echo "== pending check"
  # Pending must be the expected list, or part of it when an earlier attempt already ran some (the tables are
  # additive and the code rollback keeps them). Anything outside the expected list stops the release.
  pending "$L" "$R/database/migrations" > "$H/.rarel-pending"
  sort "$EXPECTED" > "$H/.rarel-exp"
  EXTRA=$(comm -23 "$H/.rarel-pending" "$H/.rarel-exp"); N=$(wc -l < "$H/.rarel-pending"); rm -f "$H/.rarel-pending" "$H/.rarel-exp"
  [ -z "$EXTRA" ] || { echo "FAIL: unexpected pending migrations; nothing changed:"; echo "$EXTRA"; exit 1; }
  echo "pending: $N of the expected $(wc -l < "$EXPECTED") migrations (the rest already ran)"
  BEFORE=$(caches "$L"); echo "caches before: $BEFORE"
  rollback() {
    echo "== ROLLBACK (code only; the new tables stay, they are additive)"
    rsync -a --delete "${EXCL[@]}" "$PRE/" "$L/"; recache "$L" "$BEFORE"; (cd "$L" && "$PHP" artisan up --no-ansi)
    # Assets that were replaced in public_html go back; files the release added stay (nothing old uses them).
    [ -d "$PRE-public" ] && rsync -a "$PRE-public/" "$PUB/" && echo "public assets restored from $PRE-public"
    smoke "$L" "${SMOKE_PAGES[@]}" && echo "ROLLED_BACK=ok" || echo "ROLLED_BACK=CHECK_NOW"
    exit 1
  }
  echo "== upgrade"
  (cd "$L" && "$PHP" artisan down --retry=30 --no-ansi)
  rsync -a "${EXCL[@]}" "$R/" "$L/" || rollback
  ai_require "$L"
  echo "public assets:"; rsync -a --itemize-changes "${PUBEXCL[@]}" --backup --backup-dir="$PRE-public" "$R/public/" "$PUB/" || rollback
  (cd "$L" && "$PHP" artisan migrate --force --no-ansi); MIG=$?; echo "MIGRATE_EXIT=$MIG"; [ "$MIG" = 0 ] || rollback
  echo "pending after: $(pending "$L" | wc -l)"
  recache "$L" "$BEFORE" || rollback
  (cd "$L" && "$PHP" artisan up --no-ansi)
  echo "== smoke"
  smoke "$L" "${SMOKE_PAGES[@]}" "${NEW_PAGES[@]}" || rollback
  for p in "${SMOKE_PAGES[@]}" "${NEW_PAGES[@]}"; do
    # A single error page can be the hosting's database refusing one connection; re-check before deciding.
    for try in 1 2 3; do
      code=$(curl -s -o /dev/null -m 20 -w '%{http_code}' "https://${p%%|*}${p#*|}"); echo "  web: $code ${p%%|*}${p#*|} (try $try)"
      case "$code" in 5*|000) sleep 10;; *) break;; esac
    done
    case "$code" in 5*|000) rollback;; esac
  done
  # Lets Super Admin publish a POS version only once the server runs its revision (Update POS, 18 Dec brief).
  printf '{"rev":"%s","released_at":"%s"}\n' "$(git -C "$ROOT" rev-parse HEAD)" "$(date -u '+%FT%TZ')" > "$L/storage/app/ra-release.json"
  echo "RELEASE=ok $(git -C "$ROOT" rev-parse HEAD)"
  pack_copies 4 || true
  ;;

packcopies)
  pack_copies "$(tr -dc 0-9 < "$CTL/pack-max" 2>/dev/null | grep . || echo 5)"
  ;;

cataloguenames)
  # Read-only: every name in the Super Admin catalogue, into a private file in ~/backups.
  "$PHP" "$ROOT/deploy/cpanel/catalogue-names.php" "$L" > "$H/backups/catalogue-names.tsv" || { echo "FAIL: could not read"; exit 1; }
  wc -l "$H/backups/catalogue-names.tsv"
  ;;

cataloguecheck)
  # Counts what the full device list would add to the Super Admin catalogue. Saves nothing.
  (cd "$L" && "$PHP" artisan ra:full-catalogue --no-ansi) || { echo "FAIL: check did not finish"; exit 1; }
  ;;

catalogueload)
  # Adds the full device list to the Super Admin catalogue. That table is copied first; no shop's devices or prices are touched.
  mycnf "$L/.env" "$H/.rarel.cnf"
  mysqldump --defaults-extra-file="$H/.rarel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$L/.env")" ra_master_catalogue \
    | gzip > "$H/backups/master-catalogue-$TS.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.rarel.cnf"
  [ "$rc" = 0 ] && gzip -t "$H/backups/master-catalogue-$TS.sql.gz" || { echo "FAIL: backup did not verify; nothing changed"; exit 1; }
  echo "backup ok: ~/backups/master-catalogue-$TS.sql.gz"
  (cd "$L" && "$PHP" artisan ra:full-catalogue --apply --no-ansi) || { echo "FAIL: nothing was saved"; exit 1; }
  ;;

menulist)
  # Read-only: shop inventory with sidebar style, and which RA_* on/off switches the live .env sets (names and
  # true/false only; any other value is not printed).
  (cd "$L" && "$PHP" artisan ra:menus --list --no-ansi)
  echo "live switches:"; grep -E '^RA_[A-Z0-9_]+=(true|false|0|1|"true"|"false")$' "$L/.env" | sed 's/^/  /'
  ;;

menuconvert|menurevert)
  # Layout only. Shop ids come from ~/ra-release-control/menu-shops (comma separated), written just before the deploy.
  # Takes a database backup first; the command records every change so "menurevert" undoes the last batch exactly.
  mycnf "$L/.env" "$H/.rarel.cnf"
  mysqldump --defaults-extra-file="$H/.rarel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$L/.env")" ra_shops ra_menu_style_changes \
    | gzip > "$H/backups/menus-$TS.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.rarel.cnf"
  [ "$rc" = 0 ] && gzip -t "$H/backups/menus-$TS.sql.gz" || { echo "FAIL: backup did not verify; nothing changed"; exit 1; }
  echo "backup ok: ~/backups/menus-$TS.sql.gz"
  if [ "$ACTION" = menuconvert ]; then
    IDS=$(tr -dc '0-9,' < "$CTL/menu-shops" 2>/dev/null); rm -f "$CTL/menu-shops"
    [ -n "$IDS" ] || { echo "FAIL: no shop ids in menu-shops; nothing changed"; exit 1; }
    (cd "$L" && "$PHP" artisan ra:menus --shops="$IDS" --no-ansi)
  else
    (cd "$L" && "$PHP" artisan ra:menus --revert=last --no-ansi)
  fi
  ;;

starteron|starteroff)
  # Sets only RA_STARTER_MENUS in the live .env (a dated copy is kept first, owner-readable only); prints no values.
  # It affects shops converted with menuconvert and shops created from now on; every other shop keeps the full sidebar.
  cp -p "$L/.env" "$H/backups/env-$TS" && chmod 600 "$H/backups/env-$TS" || { echo "FAIL: could not copy .env; nothing changed"; exit 1; }
  V=$([ "$ACTION" = starteron ] && echo true || echo false)
  BEFORE=$(caches "$L"); setenv RA_STARTER_MENUS "$V" "$L/.env"; recache "$L" "$BEFORE"
  echo "RA_STARTER_MENUS=$(envget RA_STARTER_MENUS "$L/.env") (copy of the previous .env: ~/backups/env-$TS)"
  smoke "$L" "${SMOKE_PAGES[@]}" || { cp -p "$H/backups/env-$TS" "$L/.env"; recache "$L" "$BEFORE"; echo "ROLLED_BACK: smoke failed, previous .env restored"; exit 1; }
  echo "SWITCH=ok"
  ;;

switches)
  # Owner-approved on/off switches only. Every line is checked against SWITCH_ALLOW before anything changes; a dated copy of
  # the .env is kept and restored if the smoke test fails. Prints only the switch names and their new values.
  REQ=$(tr -dc 'A-Za-z0-9_=|,:\n' < "$CTL/switches" 2>/dev/null)
  # Keep this independent from payment, exchange and legacy switches. The old
  # filtered string only selects the guard. Never use it to write a host list.
  # Each isolated pilot switch must be the only entry in its request.
  REVIEW=0
  if [[ "$REQ" == *RA_MOBILE_BOOTH_TESTWEB* ]]; then
    if ! [[ "$REQ" =~ ^RA_MOBILE_BOOTH_TESTWEB=(true|false)$ ]] ||
       ! { printf '%s\n' "$REQ" | cmp -s "$CTL/switches" - || printf '%s' "$REQ" | cmp -s "$CTL/switches" -; }; then
      rm -f "$CTL/switches"
      echo "FAIL: expected one exact Mobile Booth testweb switch"; exit 1
    fi
    REVIEW=1
  fi
  if [[ "$REQ" == *RA_WORKING_TESTWEB_CHECKOUT* ]]; then
    if ! [[ "$REQ" =~ ^RA_WORKING_TESTWEB_CHECKOUT=(true|false)$ ]] ||
       ! { printf '%s\n' "$REQ" | cmp -s "$CTL/switches" - || printf '%s' "$REQ" | cmp -s "$CTL/switches" -; }; then
      rm -f "$CTL/switches"
      echo "FAIL: expected one exact working testweb checkout switch"; exit 1
    fi
    REVIEW=1
  fi
  if [[ "$REQ" == *RA_PHONELABS_SELL* ]]; then
    if ! [[ "$REQ" =~ ^RA_PHONELABS_SELL_KEY_REVIEW=(true|false)$ ]] ||
       ! { printf '%s\n' "$REQ" | cmp -s "$CTL/switches" - || printf '%s' "$REQ" | cmp -s "$CTL/switches" -; }; then
      rm -f "$CTL/switches"
      echo "FAIL: expected a single PhoneLabs review switch"; exit 1
    fi
    REVIEW=1
  fi
  QUICK=0
  if [[ "$REQ" == *RA_QUICK_MODELS* || "$REQ" == *RA_PHONELABS_QUICK_MODELS* ]]; then
    QUICK=1
    quick_reject() {
      rm -f "$CTL/switches"
      echo "FAIL: invalid quick-model switches; nothing changed"; exit 1
    }
    REQ=$(LC_ALL=C tr -dc 'A-Za-z0-9_=,.:\n-' < "$CTL/switches") || quick_reject
    # Bash drops trailing LFs and cannot hold NULs. Compare with the untouched bytes.
    { printf '%s\n' "$REQ" | cmp -s "$CTL/switches" - || printf '%s' "$REQ" | cmp -s "$CTL/switches" -; } || quick_reject
    declare -A QUICK_SEEN=()
    while IFS= read -r LINE; do
      [[ "$LINE" == *=* ]] || quick_reject
      N=${LINE%%=*}
      V=${LINE#*=}
      case "$N" in
        RA_PHONELABS_QUICK_MODELS|RA_QUICK_MODELS_FULL_NAME|RA_QUICK_MODELS_ALL)
          [[ "$V" == true || "$V" == false || "$V" == off ]] || quick_reject ;;
        RA_QUICK_MODELS_TARGETS)
          if [[ -n "$V" && "$V" != off ]]; then
            # Use the deployed renderer's exact signed host/shop/branch inventory.
            "$PHP" -r '
              require $argv[1]."/app/Services/RaCollectionRollout.php";
              require $argv[1]."/app/Services/RaQuickModels.php";
              exit(\App\Services\RaQuickModels::targets($argv[2]) ? 0 : 1);
            ' -- "$L" "$V" || quick_reject
          fi ;;
        *) quick_reject ;;
      esac
      [[ -z "${QUICK_SEEN[$N]:-}" ]] || quick_reject
      QUICK_SEEN[$N]=1
    done <<< "$REQ"
  fi
  if [[ "$REQ" == *RA_TESTWEB_EXTRA_SITES* ]]; then
    # Test websites added without a release. One exact line; the deployed code decides which sites are valid.
    QUICK=1
    extra_reject() { rm -f "$CTL/switches"; echo "FAIL: invalid extra test website list; nothing changed"; exit 1; }
    REQ=$(LC_ALL=C tr -dc 'A-Za-z0-9_=,.:\n-' < "$CTL/switches") || extra_reject
    { printf '%s\n' "$REQ" | cmp -s "$CTL/switches" - || printf '%s' "$REQ" | cmp -s "$CTL/switches" -; } || extra_reject
    [[ "$REQ" == RA_TESTWEB_EXTRA_SITES=* && "$REQ" != *$'\n'* ]] || extra_reject
    V=${REQ#*=}
    if [[ -n "$V" && "$V" != off ]]; then
      "$PHP" -r '
        require $argv[1]."/app/Services/RaCollectionRollout.php";
        require $argv[1]."/app/Services/RaQuickModels.php";
        exit(\App\Services\RaQuickModels::extraSites($argv[2]) ? 0 : 1);
      ' -- "$L" "$V" || extra_reject
    fi
  fi
  EXCHANGE_KEY=
  if [[ "$REQ" == *RA_PHONELABS_EXCHANGE* ]]; then
    if ! [[ "$REQ" =~ ^RA_PHONELABS_EXCHANGE_(ENABLED|RECONCILE)=(true|false)$ ]] ||
       ! { printf '%s\n' "$REQ" | cmp -s "$CTL/switches" - || printf '%s' "$REQ" | cmp -s "$CTL/switches" -; }; then
      rm -f "$CTL/switches"
      echo "FAIL: expected one exact PhoneLabs exchange switch; nothing changed"; exit 1
    fi
    EXCHANGE_KEY=${REQ%%=*}
    EXCHANGE_VALUE=${REQ#*=}
    exchange_check() {
      (cd "$L" && "$PHP" artisan ra:exchange-release-check "$EXCHANGE_KEY" "$EXCHANGE_VALUE" "$1" --no-ansi) >/dev/null 2>&1
    }
    if [ "$EXCHANGE_VALUE" = true ]; then
      PIN=$(grep '^RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT=' "$L/.env" | cut -d= -f2-)
      if ! [[ "$PIN" =~ ^acct_[a-zA-Z0-9]+$ ]] || ! exchange_check "$PIN"; then
        rm -f "$CTL/switches"
        echo "FAIL: verify PhoneLabs site, payment prerequisites and merchant; nothing changed"; exit 1
      fi
    fi
  fi
  # Require the PhoneLabs pin alone, byte-for-byte, so tr cannot silently rewrite an account ID.
  if [[ "$REQ" == *RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT* ]]; then
    if [[ "$REQ" != RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT=* || "$REQ" == *$'\n'* ]] ||
       ! { printf '%s\n' "$REQ" | cmp -s "$CTL/switches" - || printf '%s' "$REQ" | cmp -s "$CTL/switches" -; }; then
      rm -f "$CTL/switches"
      echo "FAIL: expected a single PhoneLabs account switch; nothing changed"; exit 1
    fi
  fi
  # Exact postcode cohort must not be changed by tr. Compare raw bytes using stdin:
  # jailed cPanel shells may not support /dev/fd process substitution.
  POSTCODE=0
  if [[ "$REQ" == *RA_POSTCODE_LOCAL_SHOPS* ]]; then
    POSTCODE=1
    if [[ "$REQ" != RA_POSTCODE_LOCAL_SHOPS=* || "$REQ" == *$'\n'* ]] ||
       ! { printf '%s\n' "$REQ" | cmp -s "$CTL/switches" - || printf '%s' "$REQ" | cmp -s "$CTL/switches" -; }; then
      rm -f "$CTL/switches"
      echo "FAIL: expected one byte-exact postcode shop switch; nothing changed"; exit 1
    fi
  fi
  rm -f "$CTL/switches"
  [ -n "$REQ" ] || { echo "FAIL: no switches requested; nothing changed"; exit 1; }
  while IFS='=' read -r N V; do
    [ -z "$N" ] && continue
    if [ "$QUICK" = 1 ]; then continue; fi
    A=${SWITCH_ALLOW[$N]:-}
    if [ "$N" = RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT ]; then
      printf '%s\n' "$REQ" | LC_ALL=C grep -qxE "$N=($A)" || { echo "FAIL: invalid PhoneLabs account; nothing changed"; exit 1; }
    fi
    [ -n "$A" ] && echo "$V" | grep -qxE "$A" || { echo "FAIL: $N=$V is not an allowed switch value; nothing changed"; exit 1; }
  done <<< "$REQ"
  cp -p "$L/.env" "$H/backups/env-$TS" && chmod 600 "$H/backups/env-$TS" || { echo "FAIL: could not copy .env; nothing changed"; exit 1; }
  BEFORE=$(caches "$L")
  while IFS='=' read -r N V; do
    [ -n "$N" ] || continue
    if ! setenv "$N" "$V" "$L/.env" || { { [ "$QUICK" = 1 ] || [ "$POSTCODE" = 1 ] || [ "$REVIEW" = 1 ]; } && ! grep -Fxq "$N=$V" "$L/.env"; }; then
      cp -p "$H/backups/env-$TS" "$L/.env"
      echo "ROLLED_BACK: switch write failed"; exit 1
    fi
    echo "$N=$(envget "$N" "$L/.env")"
  done <<< "$REQ"
  recache "$L" "$BEFORE"
  if [ -n "$EXCHANGE_KEY" ] && { [ "$(envget "$EXCHANGE_KEY" "$L/.env")" != "$EXCHANGE_VALUE" ] || ! exchange_check applied; }; then
    cp -p "$H/backups/env-$TS" "$L/.env"; recache "$L" "$BEFORE"
    echo "ROLLED_BACK: exchange configuration did not take effect"; exit 1
  fi
  echo "(copy of the previous .env: ~/backups/env-$TS)"
  smoke "$L" "${SMOKE_PAGES[@]}" || { cp -p "$H/backups/env-$TS" "$L/.env"; recache "$L" "$BEFORE"; echo "ROLLED_BACK: smoke failed, previous .env restored"; exit 1; }
  echo "SWITCH=ok"
  ;;

switchesundo)
  # Puts back the .env copy the last switches/starter action kept (the copy of the current .env is kept too), then smoke tests.
  # Prints only the RA_* on/off switch names and true/false values, as menulist does.
  PREV=$(ls -1 "$H"/backups/env-[0-9]* 2>/dev/null | sort | tail -1)
  [ -n "$PREV" ] || { echo "FAIL: no .env copy to put back; nothing changed"; exit 1; }
  cp -p "$L/.env" "$H/backups/env-undo-$TS" && chmod 600 "$H/backups/env-undo-$TS" || { echo "FAIL: could not copy .env; nothing changed"; exit 1; }
  BEFORE=$(caches "$L")
  cp -p "$PREV" "$L/.env"; recache "$L" "$BEFORE"
  echo "put back: ~/backups/$(basename "$PREV") (the .env before this undo: ~/backups/env-undo-$TS)"
  echo "live switches:"; grep -E '^RA_[A-Z0-9_]+=(true|false|0|1|"true"|"false")$' "$L/.env" | sed 's/^/  /'
  smoke "$L" "${SMOKE_PAGES[@]}" || { cp -p "$H/backups/env-undo-$TS" "$L/.env"; recache "$L" "$BEFORE"; echo "ROLLED_BACK: smoke failed, .env from before the undo restored"; exit 1; }
  echo "UNDO=ok"
  ;;

sptcopy)
  # Owner-approved in words: applies the saved "Copy SPT into the POS" preview whose reference is in ~/ra-release-control/spt-copy.
  REF=$(tr -dc 'a-f0-9' < "$CTL/spt-copy" 2>/dev/null | head -c 64); rm -f "$CTL/spt-copy"
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ ${#REF} -ge 12 ] && [ -n "$SHOP" ] || { echo "FAIL: no reference or shop; nothing changed"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:spt-copy-apply "$SHOP" "$REF" --no-ansi 2>&1 | tail -20)
  ;;

sptcheck)
  # Read-only: each SPT App dashboard page against SPT's live API (counts, column fill and field names; never values).
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  (cd "$L" && "$PHP" artisan ra:spt-check --no-ansi --writes ${SHOP:+--copy-preview=$SHOP} 2>&1 | tail -90)
  (cd "$L" && "$PHP" artisan ra:spt-sync --dry-run --no-ansi 2>&1 | sed 's/^/sync dry run: /' | tail -5)
  ;;

sptbackup)
  # 19 Dec call: "make a record properly before doing that". Full database dump (restorable as a whole), verified, then the
  # SPT shop's catalogue row counts so a later check can compare. Changes nothing.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing done"; exit 1; }
  mycnf "$L/.env" "$H/.rarel.cnf"
  mysqldump --defaults-extra-file="$H/.rarel.cnf" --single-transaction --quick --no-tablespaces --routines "$(envget DB_DATABASE "$L/.env")" \
    | gzip > "$H/backups/spt-before-catalogue-$TS.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.rarel.cnf"
  gzip -t "$H/backups/spt-before-catalogue-$TS.sql.gz" && [ "$rc" = 0 ] && [ "$(zcat "$H/backups/spt-before-catalogue-$TS.sql.gz" | grep -c 'CREATE TABLE')" -gt 50 ] \
    || { echo "FAIL: backup did not verify (rc=$rc)"; exit 1; }
  echo "BACKUP=ok ~/backups/spt-before-catalogue-$TS.sql.gz ($(du -h "$H/backups/spt-before-catalogue-$TS.sql.gz" | cut -f1), $(zcat "$H/backups/spt-before-catalogue-$TS.sql.gz" | grep -c 'CREATE TABLE') tables)"
  (cd "$L" && "$PHP" artisan ra:spt-step-check "$SHOP" --counts --no-ansi 2>&1 | sed 's/^/  shop rows: /' | tail -12)
  ;;

sptfullcopy)
  # 26 Dec: "take a backup of SPT before I start testing". The whole POS database, the POS's saved files, and this shop's own rows
  # plus everything SPT's app sends. Reads only; deletes nothing. The hosting backup of SPT's own cPanel is taken there.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing done"; exit 1; }
  D="$H/backups/spt-full-$TS"; mkdir -p "$D" && chmod 700 "$D"
  mycnf "$L/.env" "$H/.rarel.cnf"
  mysqldump --defaults-extra-file="$H/.rarel.cnf" --single-transaction --quick --no-tablespaces --routines "$(envget DB_DATABASE "$L/.env")" | gzip > "$D/pos-database.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.rarel.cnf"
  gzip -t "$D/pos-database.sql.gz" && [ "$rc" = 0 ] && [ "$(zcat "$D/pos-database.sql.gz" | grep -c 'CREATE TABLE')" -gt 50 ] && zcat "$D/pos-database.sql.gz" | tail -1 | grep -q 'Dump completed' \
    || { echo "FAIL: the database copy did not verify (rc=$rc)"; exit 1; }
  echo "database: ok, $(zcat "$D/pos-database.sql.gz" | wc -c) bytes unpacked, $(zcat "$D/pos-database.sql.gz" | grep -c 'CREATE TABLE') tables"
  echo "saved files: $(du -sm "$L/storage/app" | cut -f1) MB"
  tar -czf "$D/pos-files.tar.gz" -C "$L/storage" app; rc=$?
  A=$(find "$L/storage/app" -type f | wc -l); B=$(tar -tzf "$D/pos-files.tar.gz" | grep -vc '/$')
  echo "files packed: $B of $A (tar $rc)"; [ "$rc" = 0 ] && [ "$B" -ge "$A" ] || { echo "FAIL: the files copy did not verify"; exit 1; }
  timeout 900 "$PHP" -d memory_limit=512M "$ROOT/deploy/cpanel/spt-copy.php" "$L" "$SHOP" "$D" 2>&1 | tail -60
  chmod 600 "$D"/*; echo "folder: ~/backups/spt-full-$TS ($(du -sm "$D" | cut -f1) MB, $(ls "$D" | wc -l) files)"
  ;;

sptsteps)
  # Read-only (19 Dec call): SPT vs POS step by step: 1 brands, 2 device types, 3 models, 4 products, 5 stock and prices.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing checked"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:spt-step-check "$SHOP" --no-ansi 2>&1 | tail -90)
  ;;

catdefaults|catdefaultsapply|catdefaultsundo)
  # 19 Dec call: Series step off for every shop; SPT Manchester shows Brand before Device type. Undoable.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing done"; exit 1; }
  case "$ACTION" in catdefaultsapply) OPT=--apply;; catdefaultsundo) OPT=--undo;; *) OPT=;; esac
  (cd "$L" && "$PHP" artisan ra:catalogue-defaults --brand-first="$SHOP" $OPT --no-ansi 2>&1 | tail -20)
  ;;

spttrade|spttradeapply|spttradeundo)
  # 19 Dec call: SPT Manchester was made retail-only, which hides Invite a shop. Sets it to retail + trade, undoable.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing done"; exit 1; }
  case "$ACTION" in spttradeapply) OPT=--apply;; spttradeundo) OPT=--undo;; *) OPT=;; esac
  (cd "$L" && "$PHP" artisan ra:shop-trade-mode "$SHOP" $OPT --no-ansi 2>&1 | tail -10)
  ;;

spttype|spttypeapply|spttypeundo)
  # 19 Dec call (owner's yes): move SPT models whose POS device type differs from their SPT device line (iPads, Honor Pads
  # -> Tablet). Preview by default; apply records every before-value so spttypeundo puts it back. Nothing else changes.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing done"; exit 1; }
  case "$ACTION" in spttypeapply) OPT=--apply;; spttypeundo) OPT=--undo;; *) OPT=;; esac
  (cd "$L" && "$PHP" artisan ra:spt-type-fix "$SHOP" $OPT --no-ansi 2>&1 | tail -40)
  ;;

sptmatch)
  # Read-only (19 Dec call): which POS products can be matched to SPT brand, device type and model. Changes nothing.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing checked"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:spt-catalogue-match "$SHOP" --csv="$H/backups/spt-catalogue-match-$TS.csv" --no-ansi 2>&1 | tail -80)
  ;;

sptposmail|sptposmailapply)
  # Owner, 19 Dec call: SPT's pos@<domain> mailbox, created on our own cPanel hosting and connected to the POS Mailbox.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing done"; exit 1; }
  [ "$ACTION" = sptposmailapply ] && OPT=--apply || OPT=
  (cd "$L" && "$PHP" artisan ra:email:default-mailbox --shop="$SHOP" $OPT --no-ansi 2>&1 | tail -10; "$PHP" artisan ra:mailbox-check "$SHOP" --no-ansi 2>&1 | tail -12)
  ;;

posmailall|posmailallapply)
  # Owner, 19 Dec call: pos@<domain> for every approved shop, created on our hosting with a generated password and
  # connected to its POS Mailbox. Preview says per shop what would happen; apply never resets an existing address.
  [ "$ACTION" = posmailallapply ] && OPT=--apply || OPT=
  (cd "$L" && "$PHP" artisan ra:email:default-mailbox --hosting $OPT --no-ansi 2>&1 | tail -60)
  ;;

posmailreset)
  # Owner, 19 Dec call: "reset the password ... for all the POS". Only the shop ids listed in the control file are touched.
  IDS=$(tr -d ' \r\n' < "$H/ra-release-control/posmailreset-shops" 2>/dev/null)
  echo "$IDS" | grep -Eq '^[0-9]{1,6}(,[0-9]{1,6}){0,49}$' || { echo "FAIL: posmailreset-shops must list shop ids like 3,19,20; nothing done"; exit 1; }
  for S in ${IDS//,/ }; do
    (cd "$L" && "$PHP" artisan ra:email:default-mailbox --shop="$S" --hosting --apply --reset-existing --no-ansi 2>&1 | tail -3)
  done
  ;;

mailcheck)
  # Read-only (19 Dec call): the SPT shop's pos@ mailbox: switches, domains, mailbox rows, requests, and whether WHM has it.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing checked"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:mailbox-check "$SHOP" --hosting --no-ansi 2>&1 | tail -30)
  ;;
mailsetpass)
  # Owner-approved (19 Dec call, Allow card): set SPT's pos@ to the password left in the control file mailsetpass-pw
  # (one line), then delete that file at once. The password is passed on standard input and never printed.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  PWF="$H/ra-release-control/mailsetpass-pw"
  [ -n "$SHOP" ] && [ -s "$PWF" ] || { rm -f "$PWF"; echo "FAIL: no SPT shop or no password file; nothing changed"; exit 1; }
  PW=$(head -1 "$PWF" | tr -d '\r\n'); rm -f "$PWF"
  ADDR=$(cd "$L" && "$PHP" artisan ra:mailbox-check "$SHOP" --no-ansi 2>/dev/null | grep -oE 'pos address=pos@[a-z0-9.-]+' | cut -d= -f2)
  [ -n "$ADDR" ] || { PW=; echo "FAIL: SPT has no pos@ address; nothing changed"; exit 1; }
  printf '%s' "$PW" | (cd "$L" && "$PHP" artisan ra:mailbox-set-password "$SHOP" "$ADDR" --no-ansi 2>&1 | tail -5); PW=
  [ -e "$PWF" ] && echo "WARN: password file still present" || echo "password file removed"
  ;;
sptpricesopen)
  # Owner (21 Dec): SPT's websites show prices to everyone; SPT can switch it back in Website settings. Ordering still needs sign-in.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing changed"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:website-price-access "$SHOP" open --no-ansi 2>&1 | tail -3)
  ;;
mailsendtest)
  # Owner asked (19 Dec call): before moving the SPT app's sign-up emails to pos@, prove pos@ can send.
  # One message from SPT's pos@ to itself only, plus the public SPF/DKIM/DMARC records. No password printed.
  SHOP=$(grep -E '^RA_SPT_DASHBOARD_SHOP_IDS=[0-9]{1,6}$' "$L/.env" | tail -1 | cut -d= -f2)
  [ -n "$SHOP" ] || { echo "FAIL: no SPT shop set; nothing sent"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:mailbox-check "$SHOP" --send-test --no-ansi 2>&1 | tail -20)
  ;;

whmcheck)
  # Read-only: refresh the cached settings (so newly added RA_WHM_* lines are read), then list accounts and print the count only.
  (cd "$L" && "$PHP" artisan config:cache --no-ansi >/dev/null 2>&1; "$PHP" artisan ra:whm-check --no-ansi 2>&1 | tail -8)
  ;;

formcheck)
  # Read-only (owner, 21 Dec call): which account holds one website and where its forms send email. Changes nothing.
  DOM=$(tr -d ' \r\n' < "$CTL/formcheck-domain" 2>/dev/null | tr 'A-Z' 'a-z')
  echo "$DOM" | grep -Eq '^[a-z0-9-]+(\.[a-z0-9-]+)+$' || { echo "FAIL: formcheck-domain must hold one domain name; nothing checked"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:hosting-form-check "$DOM" --no-ansi 2>&1 | tail -60)
  ;;

bridgecheck)
  # Read-only (Stripe website checkout follow-up): which bridged shop sites still lack shop-paid.php in .htaccess.
  (cd "$L" && "$PHP" artisan ra:bridge-paid --no-ansi 2>&1 | tail -60)
  ;;
bridgepaid|bridgepaidundo)
  # Owner-approved per host: hosts listed in control file bridgepaid-hosts (one line, comma-separated). A dated copy is kept.
  HOSTS=$(tr -d ' \r\n' < "$CTL/bridgepaid-hosts" 2>/dev/null | tr 'A-Z' 'a-z'); rm -f "$CTL/bridgepaid-hosts"
  echo "$HOSTS" | grep -Eq '^[a-z0-9.-]+(,[a-z0-9.-]+){0,49}$' || { echo "FAIL: bridgepaid-hosts must list host names; nothing changed"; exit 1; }
  FLAG=--apply; [ "$ACTION" = bridgepaidundo ] && FLAG=--undo
  (cd "$L" && "$PHP" artisan ra:bridge-paid $FLAG --hosts="$HOSTS" --no-ansi 2>&1 | tail -60)
  ;;

emaildesigncheck)
  # Read-only: renders the Email Management templates in the designs, in memory. Prints shop ids and counts; sends nothing.
  (cd "$L" && "$PHP" artisan ra:email-template-designs-check --no-ansi 2>&1 | tail -60)
  ;;

aichatburnley)
  # Owner-approved (22 Dec): sets only the worker verifier (a SHA-256, not a secret) and adds shop 3 to the shop list,
  # keeping any ids already there. Stops if the list is "*" (every shop) or not a plain id list. Dated .env copy kept.
  KS=RA_AI_FEATURE_CHAT_SHOPS; KV=RA_AI_FEATURE_CHAT_WORKER_SHA256
  NEWV=eb4928a5ebbd41bde00ace3c389ccae2c0f0a3c2ffff8c224899b5c0ccf8c6ed
  show() { local v; v=$(envget "$1" "$L/.env"); if [ -z "$v" ]; then echo "$1: not set"; elif echo "$v" | grep -qxE "$2"; then echo "$1: $v"; else echo "$1: set to an unexpected value (not printed)"; fi; }
  OLD=$(envget "$KS" "$L/.env" | tr -d ' ')
  echo "BEFORE"; show "$KS" '[0-9, *]+'; show "$KV" '[a-f0-9]{64}'
  echo "$OLD" | grep -qxE '([0-9]+(,[0-9]+)*)?' || { echo "FAIL: the shop list is not a plain list of ids; nothing changed"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:menus --list --no-ansi) | grep -q '#3 .*(phone-labs-burnley) status=approved' || { echo "FAIL: shop 3 is not Phone Labs Burnley; nothing changed"; exit 1; }
  case ",$OLD," in *,3,*) NEW=$OLD;; ,,) NEW=3;; *) NEW=$OLD,3;; esac
  cp -p "$L/.env" "$H/backups/env-$TS" && chmod 600 "$H/backups/env-$TS" || { echo "FAIL: could not copy .env; nothing changed"; exit 1; }
  BEFORE=$(caches "$L")
  setenv "$KS" "$NEW" "$L/.env"; setenv "$KV" "$NEWV" "$L/.env"
  recache "$L" "$BEFORE"
  echo "AFTER"; show "$KS" '[0-9, *]+'; show "$KV" '[a-f0-9]{64}'
  echo "lines changed in .env: $(diff "$H/backups/env-$TS" "$L/.env" | grep -c '^>') (names: $(diff "$H/backups/env-$TS" "$L/.env" | grep '^[<>]' | sed -E 's/^[<>] ?([A-Za-z0-9_]*).*/\1/' | sort -u | tr '\n' ' '))"
  echo "backup: ~/backups/env-$TS"
  smoke "$L" "${SMOKE_PAGES[@]}" || { cp -p "$H/backups/env-$TS" "$L/.env"; recache "$L" "$BEFORE"; echo "ROLLED_BACK: smoke failed, previous .env restored"; exit 1; }
  echo "AICHAT=ok"
  ;;

freelicences|freelicencesapply)
  # Owner, 22 Dec: shops already on the hosting get the website licence free. Shop links are in the private control file.
  "$PHP" "$ROOT/deploy/cpanel/free-licences.php" "$L" "$CTL/free-licence-links" "$([ "$ACTION" = freelicencesapply ] && echo apply)" 2>&1 | tail -120
  ;;

ownergrants|ownergrantsapply)
  # Free website licence or Repair Agent Pro tier for the shops in the private control file. Preview unless "apply".
  "$PHP" "$ROOT/deploy/cpanel/owner-grants.php" "$L" "$CTL/owner-grants" "$([ "$ACTION" = ownergrantsapply ] && echo apply)" 2>&1 | tail -40
  ;;

testshopcheck|testshopon|testshopoff)
  # New features on or off for the one test shop, which the script itself names. testshopcheck saves nothing.
  case "$ACTION" in testshopon) OPT=apply;; testshopoff) OPT=undo;; *) OPT=;; esac
  "$PHP" "$ROOT/deploy/cpanel/test-shop-switches.php" "$L" $OPT 2>&1 | tail -20
  ;;

oldsitepreview|oldsiteload|oldsiteundo)
  # One shop's own old-website models, repairs and prices into its empty POS. The private list names the shop. Undo takes out only what was added.
  "$PHP" "$ROOT/deploy/cpanel/old-site-load.php" "$L" "$H/ra-release-control/old-site-list.json" "$(case "$ACTION" in oldsiteload) echo apply;; oldsiteundo) echo undo;; *) echo preview;; esac)" 2>&1 | tail -30
  ;;

shopjobscheck|shopjobson|shopjobsoff)
  # The five set jobs for the one test shop, which the script itself names. shopjobscheck saves nothing.
  "$PHP" "$ROOT/deploy/cpanel/shop-jobs.php" "$L" "$(case "$ACTION" in shopjobson) echo apply;; shopjobsoff) echo undo;; esac)" 2>&1 | tail -45
  ;;

capacitycheck)
  # Read-only: sizes and limits for our own two domains, before any move.
  "$PHP" "$ROOT/deploy/cpanel/capacity-check.php" "$L" 2>&1 | tail -30
  (cd "$H" && timeout 60 du -m --max-depth=1 . 2>/dev/null | sort -rn | head -25)
  free -m 2>/dev/null | head -2; nproc
  ;;

backuplist)
  # Read-only: what is in the home folder and the backups folder, with size and date. Names only, never contents. Deletes nothing.
  cd "$H" && for f in .[!.]* * backups/* ra-backups/*; do
    [ -L "$f" ] && { echo "link | 0 | - | $f -> $(readlink "$f")"; continue; }
    [ -e "$f" ] || continue
    m=$(du -sm "$f" 2>/dev/null | cut -f1); n=$([ -d "$f" ] && find "$f" 2>/dev/null | wc -l || echo 1)
    [ "${m:-0}" -ge 2 ] || [ "$n" -ge 500 ] && echo "$([ -d "$f" ] && echo folder || echo file) | $m MB | $n | $(date -u -r "$f" '+%F %H:%M') | $f"
  done
  echo "small backup files not shown: $(find backups -maxdepth 1 -type f -size -2M | wc -l)"
  echo "app uses: $(readlink -f "$L" 2>/dev/null)"
  ;;

accountcheck)
  # Read-only.
  "$PHP" "$ROOT/deploy/cpanel/account-check.php" "$L" 2>&1 | tail -120
  ;;

growcheck|growcheckall)
  # The six call ideas, tried as the owner of the test shop, or of every open shop. Everything is undone; counts only.
  timeout 600 "$PHP" -d memory_limit=768M "$ROOT/deploy/cpanel/grow-check.php" "$L" "$([ "$ACTION" = growcheckall ] && echo all || echo 24)" 2>&1 | tail -80
  ;;

phoneviewcheck)
  # Read-only: which app each login gets on the phone, and that a look-only shop is refused changes. Counts only.
  timeout 200 "$PHP" "$ROOT/deploy/cpanel/phone-view-check.php" "$L" 23 24 3 19 25 46 47 48 2>&1 | tail -40
  ;;

tillcustomertry|tillcustomercheck)
  # New customer at checkout: tried with a made-up person, rolled back. "try" is before the switch is on.
  M=; [ "$ACTION" = tillcustomertry ] && M=forced
  timeout 90 "$PHP" "$ROOT/deploy/cpanel/till-customer-check.php" "$L" 44,3,19,24 $M 2>&1 | tail -20 | cut -c1-500
  ;;

aifindtry|aifindcheck)
  # Read-only: the search box in AI view, before and after its switch.
  M=; [ "$ACTION" = aifindtry ] && M=forced
  timeout 90 "$PHP" "$ROOT/deploy/cpanel/ai-find-check.php" "$L" 44,3,19,24 $M 2>&1 | tail -20 | cut -c1-400
  ;;

addstocklook)
  # Read-only: Add stock inside the Android app and its camera boxes.
  timeout 90 "$PHP" "$ROOT/deploy/cpanel/add-stock-look.php" "$L" 44,3,19,24,31 2>&1 | tail -20 | cut -c1-300
  ;;

appcheckoutlook)
  # Read-only: shop 44, checkout inside the Android app and its camera scan boxes. Rolled back.
  timeout 90 "$PHP" "$ROOT/deploy/cpanel/app-checkout-look.php" "$L" 44 2>&1 | tail -40 | cut -c1-400
  ;;

phoneevacheck)
  # Read-only: opens every page of the phone app for the sample shop, the test shop and SPT, and lists any that still name Eva.
  timeout 400 "$PHP" "$ROOT/deploy/cpanel/phone-eva-check.php" "$L" 25 24 23 2>&1 | tail -60
  ;;

phoneevanew)
  # Read-only, the same way, as an Android version built with Eva: is she there for these shops, and do the billing pages stay out?
  APP=eva timeout 300 "$PHP" "$ROOT/deploy/cpanel/phone-eva-check.php" "$L" 25 24 23 44 19 46 47 48 2>&1 | tail -40
  ;;

phoneaicheck)
  # Read-only, the same way: which pages of the phone app speak of any AI, for the sample shop, the test shop and Phone Labs.
  WORD='(?:AI|[Mm]ake a video|[Vv]ideo maker|Growth Centre)' timeout 500 "$PHP" "$ROOT/deploy/cpanel/phone-eva-check.php" "$L" 25 24 3 2>&1 | tail -90
  ;;

playformlook)
  # Read-only: counts behind the Google Play form questions. No names, amounts or keys.
  "$PHP" "$ROOT/deploy/cpanel/play-form-look.php" "$L" 2>&1 | tail -40
  ;;

phoneswitches)
  # Read-only: the phone app's switches, which pages have an AI company set up, and how many CRM logins have two-step. No keys or names.
  "$PHP" "$ROOT/deploy/cpanel/phone-hardware-look.php" "$L" 2>&1 | tail -40
  "$PHP" "$ROOT/deploy/cpanel/phone-hardware-look.php" "$H/soft-access-crm" crm 2>&1 | tail -10
  ;;

locktimes)
  # Read-only: when a database step last waited too long, and on which table. Values are left out.
  for f in $(ls -t "$L"/storage/logs/laravel*.log | head -2); do
    tail -c 6000000 "$f" | grep -a "1205 Lock wait" | sed -E 's/^\[([^]]*)\].*SQL: ([a-z ]+ .?[a-z_]+).*/\1 | \2/' | cut -c1-120 | tail -6
  done
  ;;

evaexam)
  # Eva's test for the phone trader menu on the real voice model, as the test shop's owner. Saves nothing, turns nothing on.
  U=$("$PHP" "$L/artisan" tinker --execute="echo 'ID='.App\Models\User::where('ra_shop_id',24)->where('ra_role','owner')->where('ra_status','active')->min('id');" 2>/dev/null | grep -oE "ID=[0-9]+" | cut -d= -f2)
  C=""; [ "$(head -1 "$HOME/ra-release-control/evaexam-mode" 2>/dev/null)" = changes ] && C="--changes"
  timeout 1500 "$PHP" "$L/artisan" ra:eva-exam "$U" $C 2>&1 | tail -150
  ;;

typedlook)
  # Read-only: which shops have the typed chat that does jobs.
  "$PHP" "$ROOT/deploy/cpanel/typed-check.php" "$L" 2>&1 | tail -20
  ;;

agentfilescheck)
  # Any Excel file in the typed chat: made-up files at the test shop, real answers, all taken back.
  "$PHP" "$ROOT/deploy/cpanel/agent-files-check.php" "$L" 2>&1 | tail -70
  ;;

banktransfercheck)
  # Bank transfer on live: pages and one practice payment at the test shop, all taken back.
  "$PHP" "$ROOT/deploy/cpanel/bank-transfer-check.php" "$L" 2>&1 | tail -30
  ;;

typedaddress)
  # Read-only: the Repair Agent page at the shop's own address, as its owner gets it.
  "$PHP" "$ROOT/deploy/cpanel/typed-address-check.php" "$L" 2>&1 | tail -20
  ;;

typednext)
  # The typed chat's code on this branch, tried in a private copy before it is live: the test shop's owner, Google for real, all taken back.
  W=$H/ra-typed-next; rm -rf "$W"; mkdir -p "$W"
  rsync -a --exclude='storage/' --exclude='bootstrap/cache/*.php' --exclude='tests/' --exclude='.env' --exclude='public/' "$L/" "$W/"
  mkdir -p "$W/storage/app" "$W/storage/framework/cache/data" "$W/storage/framework/sessions" "$W/storage/framework/views" "$W/storage/logs" "$W/public"; ln -s "$L/.env" "$W/.env"
  rsync -a "$R/app/Services/AgentChat/" "$W/app/Services/AgentChat/"; rsync -a "$R/resources/eva/" "$W/resources/eva/"
  timeout 200 "$PHP" "$ROOT/deploy/cpanel/typed-next-check.php" "$W" 2>&1 | tail -50
  rm -rf "$W"; echo "private copy deleted"
  ;;

typedrelay)
  # A browser test on a made-up shop asks Google through here for up to 7 minutes. Changes nothing.
  timeout 460 "$PHP" "$ROOT/deploy/cpanel/typed-relay.php" "$L" "$CTL" 2>&1 | tail -5
  ;;

typedcheck)
  # The same, and four typed messages answered by Google as the test shop's owner, all taken back.
  timeout 200 "$PHP" "$ROOT/deploy/cpanel/typed-check.php" "$L" ask 2>&1 | tail -40
  ;;

evaminutes)
  # Read-only: minutes a day with Eva, by shop, and what each person of shop 44 has left.
  "$PHP" "$ROOT/deploy/cpanel/eva-minutes-check.php" "$L" 44 2>&1 | tail -40
  ;;

firewalllook)
  # Read-only: which protection tools our hosting login may use.
  "$PHP" "$ROOT/deploy/cpanel/firewall-look.php" "$L" 2>&1 | tail -8 | cut -c1-1500
  ;;

connectortry|connectorcheck)
  # The assistant connector: public addresses, who is offered it, and one whole connection on shop 24 that is rolled back. try: as if the switch were on.
  timeout 200 "$PHP" "$ROOT/deploy/cpanel/connector-check.php" "$L" 24 3,19,44,46 $([ "$ACTION" = connectortry ] && echo forced) 2>&1 | tail -40
  ;;

phonepages)
  # Read-only: the phone trader pages for the test shop and the test copies, and that shops 19, 3 and 44 do not have them.
  timeout 300 "$PHP" "$ROOT/deploy/cpanel/phone-pages-check.php" "$L" 24 46 47 48 19 3 44 2>&1 | tail -20
  ;;

skipscheck)
  # The three authenticator skips: counts only, and a made-up owner on shop 24 that is taken back in the same step.
  "$PHP" "$ROOT/deploy/cpanel/skips-check.php" "$L" 2>&1 | tail -20
  ;;

twostepcheck)
  # Read-only: times and yes/no about two-step set-up; never a key, code or address.
  "$PHP" "$ROOT/deploy/cpanel/two-step-check.php" "$L" 2>&1 | tail -80
  ;;

evalessonsadd)
  # Owner's yes, 27 Dec: the phone call lessons for Eva, on trial (practice calls only), from ~/ra-release-control/phone-lessons.json.
  "$PHP" "$ROOT/deploy/cpanel/eva-lessons-add.php" "$L" "$H/ra-release-control/phone-lessons.json" 2>&1 | tail -20
  ;;

shutdowncheck)
  # Read-only: who can use the Shut down button, and how Eva's kept chats are doing. No codes, names or chat words.
  "$PHP" "$ROOT/deploy/cpanel/shutdown-check.php" "$L" 2>&1 | tail -60
  ;;

windowsapp|windowsappnext|windowsappnextlink|windowsapplink|windowsappoff)
  # Puts the checked Windows till app on offer (or prints a ten-minute test link, or takes it off). Never touches shop data.
  W=put; [ "$ACTION" = windowsapplink ] && W=link; [ "$ACTION" = windowsappoff ] && W=off; [ "$ACTION" = windowsappnext ] && W=next; [ "$ACTION" = windowsappnextlink ] && W=nextlink
  "$PHP" "$ROOT/deploy/cpanel/windows-app.php" "$L" /home/phonelabs/ra-release-control $W 2>&1 | tail -60
  ;;

chatsnow)
  # Writes Eva's kept chats and the public website links now, instead of waiting for the next scheduled run.
  (cd "$L" && "$PHP" artisan ra:eva-folders --no-ansi && "$PHP" artisan ra:sales-site --no-ansi) 2>&1 | tail -40
  ;;

evatestplain)
  # As evatest, without the small human sounds, to compare. In that run only.
  RA_EVA_EXPRESSIONS_SHOPS=0 EVA_PLAIN=1 timeout 560 "$PHP" "$ROOT/deploy/cpanel/eva-test.php" "$L" 2>&1 | tail -150
  ;;

evatest)
  # Asks the real voice service sample questions with Eva's training. Sample questions only; no shop records; never prints the key.
  timeout 560 "$PHP" "$ROOT/deploy/cpanel/eva-test.php" "$L" 2>&1 | tail -150
  ;;

devicemarketpreview|devicemarketload|devicemarketundo)
  # The approved buy and sell market prices from ~/ra-release-control/market-device-prices-20261226.csv. The preview is rolled back.
  [ -f "$HOME/ra-release-control/market-device-prices-20261226.csv" ] || { echo "no market-device-prices-20261226.csv"; exit 1; }
  "$PHP" "$ROOT/deploy/cpanel/device-market-prices.php" "$L" "$HOME/ra-release-control/market-device-prices-20261226.csv" "$(case "$ACTION" in devicemarketload) echo apply;; devicemarketundo) echo undo;; *) echo preview;; esac)" 2>&1 | tail -60
  ;;

marketpreview|marketload|marketundo)
  # The approved repair market prices from ~/ra-release-control/market-repair-prices-20261226.csv. The preview is rolled back.
  [ -f "$HOME/ra-release-control/market-repair-prices-20261226.csv" ] || { echo "no market-repair-prices-20261226.csv"; exit 1; }
  "$PHP" "$ROOT/deploy/cpanel/market-prices.php" "$L" "$HOME/ra-release-control/market-repair-prices-20261226.csv" "$(case "$ACTION" in marketload) echo apply;; marketundo) echo undo;; *) echo preview;; esac)" 2>&1 | tail -120
  ;;

accpricepreview|accpriceload|accpriceundo)
  # The approved accessory suggestions from ~/ra-release-control/market-accessory-prices-20261226.csv. The preview is rolled back.
  F=$CTL/market-accessory-prices-20261226.csv; [ -f "$F" ] || { echo "no accessory list"; exit 1; }; chmod 600 "$F"
  "$PHP" -d memory_limit=768M "$ROOT/deploy/cpanel/accessory-market-prices.php" "$L" "$F" "$(case "$ACTION" in accpriceload) echo apply;; accpriceundo) echo undo;; *) echo preview;; esac)" 2>&1 | tail -90
  ;;

devicesheetcheck)
  # Read-only: condition names and counts for each shop.
  "$PHP" "$ROOT/deploy/cpanel/device-sheet-check.php" "$L" 2>&1 | tail -150
  ;;

sitecopycheck)
  # Read-only: Phone Labs' own old website against its POS prices (owner, 25 Dec 2026). Saves nothing on either side.
  "$PHP" "$ROOT/deploy/cpanel/site-copy-check.php" "$L" "$ROOT/pos" 3 phonelabs.co.uk 2>&1 | tail -3000
  ;;

pricesheetcheck)
  # Read-only: counts and yes/no.
  "$PHP" "$ROOT/deploy/cpanel/price-sheet-check.php" "$L" 2>&1 | tail -200
  ;;

pricepagecheck)
  # Everything is rolled back; counts only.
  timeout 900 "$PHP" -d memory_limit=768M "$ROOT/deploy/cpanel/price-page-check.php" "$L" 2>&1 | tail -80
  ;;

googlecheck)
  # Read-only: yes/no, counts and dates; never a key.
  "$PHP" "$ROOT/deploy/cpanel/google-check.php" "$L" 2>&1 | tail -90
  ;;

googlekeyproject)
  # Read-only: which Google project Eva's key belongs to; never the key.
  "$PHP" "$ROOT/deploy/cpanel/google-key-project.php" "$L" 2>&1 | tail -20
  ;;

salessite)
  # Puts the shop website price (or Free, while free mode is on) on the public sales website. Keeps a dated copy of the pages.
  mkdir -p "$H/backups/sales-site-$TS" && cp -p "$PUB/site/pricing.html" "$PUB/site/websites.html" "$H/backups/sales-site-$TS/" || { echo "FAIL: no copy; nothing changed"; exit 1; }
  (cd "$L" && "$PHP" artisan ra:sales-site --no-ansi)
  ;;

goliveprobe)
  # Writes only to a new folder under ~/ra-backups in our own account: proves the calls Go live uses.
  "$PHP" "$ROOT/deploy/cpanel/golive-probe.php" "$L" "$(id -un)" 2>&1 | tail -20
  ;;

posaddresscheck)
  # Read-only: why a shop's own POS address does or doesn't open (names, hosting account, our record).
  "$PHP" "$ROOT/deploy/cpanel/pos-address-check.php" "$L" "$CTL/pos-address-domains" 2>&1 | tail -150
  ;;

posaddresszone)
  # Read-only: whether the hosting's own copy of a domain's names has the address, next to what the name servers say.
  "$PHP" "$ROOT/deploy/cpanel/pos-address-zone.php" "$L" "$CTL/pos-address-domains" 2>&1 | grep -vE "(testweb|testpos[23])\." | tail -110
  ;;

posaddressfix)
  # Owner asked 29 Dec 2026: connect the named POS addresses and send their record to the name servers again.
  "$PHP" "$ROOT/deploy/cpanel/pos-address-fix.php" "$L" "$CTL/pos-address-fix" 2>&1 | tail -40
  ;;

shopdomainlook)
  # Read-only: where one shop's records mention a web address.
  "$PHP" "$ROOT/deploy/cpanel/shop-domain-look.php" "$L" "$CTL/shop-domain" 2>&1 | tail -90
  ;;

shopmoveadd|shopmoveoff|shopmoveoffnow)
  # Owner asked 29 Dec 2026: one shop moves to another web address. off refuses until the new addresses open. Deletes nothing.
  "$PHP" "$ROOT/deploy/cpanel/shop-move.php" "$L" "$CTL/shop-move" "${ACTION#shopmove}" 2>&1 | tail -40
  ;;

oldposlook)
  # Read-only: what sits at one address that is not ours.
  "$PHP" "$ROOT/deploy/cpanel/old-pos-look.php" "$L" "$CTL/old-pos" 2>&1 | tail -90
  ;;

oldposbackup|oldposstate|oldposmove|oldposback)
  # Owner's yes 29 Dec 2026: back up the older pages at one address, then move them aside for ours. Deletes nothing.
  "$PHP" "$ROOT/deploy/cpanel/old-pos-swap.php" "$L" "$CTL/old-pos" "${ACTION#oldpos}" 2>&1 | tail -40
  ;;

siteseolook)
  # Read-only: how one shop website's pages are put together. The answer stays in a private file next to the control files.
  "$PHP" "$ROOT/deploy/cpanel/site-seo-look.php" "$L" "$CTL/site-seo" > "$CTL/site-seo-answer.txt" 2>&1; chmod 600 "$CTL/site-seo-answer.txt"; wc "$CTL/site-seo-answer.txt"
  ;;

siteopencheck)
  # Read-only: what a stranger gets at some pages of one site (status and head tags only).
  "$PHP" "$ROOT/deploy/cpanel/site-open-check.php" "$CTL/site-open" --images 2>&1 | tail -90
  ;;

siteread)
  # Read-only: folders and named parts of files of one shop's own website, from a private list. Never .env files.
  "$PHP" "$ROOT/deploy/cpanel/site-read.php" "$L" "$CTL/site-read.json" 2>&1 | tail -260
  ;;

sitechangelook|sitechangeapply|sitechangeundo|sitechangeexact)
  # Named files of one shop's own website, from a private plan; backs up first and puts everything back if a page stops opening.
  "$PHP" "$ROOT/deploy/cpanel/site-file-change.php" "$L" "${ACTION#sitechange}" "$CTL/site-change-plan.json" "$CTL/site-change-undo.json" 2>&1 | tail -90
  ;;

testwebcheck)
  # Read-only: which testweb addresses are answered by the POS, and which theme each shop chose.
  "$PHP" "$ROOT/deploy/cpanel/testweb-check.php" "$L" 2>&1 | tail -150
  ;;

tradesitelook)
  # Read-only: facts for a shop's trade website. Counts only.
  "$PHP" "$ROOT/deploy/cpanel/trade-site-look.php" "$L" "$CTL/trade-site" 2>&1 | tail -70
  ;;

tradesiteset)
  # A shop's trade website on its test address: joins website and stock shop, first settings, logo and pictures (trade-pics.tar). Never touches a live one.
  T="$(mktemp -d)"; [ -f "$CTL/trade-pics.tar" ] && tar -xf "$CTL/trade-pics.tar" -C "$T" --no-same-owner --no-same-permissions
  "$PHP" "$ROOT/deploy/cpanel/trade-site-set.php" "$L" "$CTL/trade-site-set.json" "$T" 2>&1 | tail -40; rm -rf "$T"
  ;;

testwebtheme|testwebthemeapply|testwebthemeundo)
  # The chosen theme on the testweb addresses in the control file. Preview unless "apply"; "undo" puts the old testweb files back.
  case "$ACTION" in *apply) OPT=apply;; *undo) OPT=undo;; *) OPT=;; esac
  "$PHP" "$ROOT/deploy/cpanel/testweb-theme.php" "$L" "$CTL/testweb-themes" $OPT 2>&1 | tail -40
  ;;

bookinghours)
  "$PHP" "$ROOT/deploy/cpanel/booking-hours.php" "$L" 2>&1 | tail -120
  ;;

policylinkcheck|policylinks)
  # Fill empty terms/privacy links from control file policy-links (check first; never overwrites a shop's own link).
  "$PHP" "$ROOT/deploy/cpanel/policy-links.php" "$L" "$CTL/policy-links" "$([ "$ACTION" = policylinks ] && echo apply)" 2>&1 | tail -60
  ;;

testwebordercheck|testweborders)
  # Check: one sample booking, always undone, no email. testweborders applies the on/off lines in the control file.
  case "$ACTION" in testweborders) OPT=apply;; *) OPT=;; esac
  "$PHP" "$ROOT/deploy/cpanel/testweb-orders.php" "$L" "$CTL/testweb-orders" $OPT 2>&1 | tail -40
  ;;

livechatcheck|livechaton|livechatoff)
  # Website chat for the shop ids in the control file live-chat-shops. Check changes nothing; on/off changes only the chat button tick.
  case "$ACTION" in livechaton) OPT=on;; livechatoff) OPT=off;; *) OPT=;; esac
  "$PHP" "$ROOT/deploy/cpanel/live-chat-shops.php" "$L" "$CTL/live-chat-shops" $OPT 2>&1 | tail -80
  ;;

themecheck)
  # Read-only: chosen, installed and published theme per shop, and what its web addresses show.
  "$PHP" "$ROOT/deploy/cpanel/theme-check.php" "$L" 2>&1 | cut -c1-400 | tail -120
  ;;

partviewscheck|partviewsclean|partviewsfetch)
  # Part views on the parts website: totals. "clean" takes our own test views of today off (control file part-views-clean, SKU=n lines).
  F=""; [ "$ACTION" = partviewsclean ] && F="$CTL/part-views-clean"
  "$PHP" "$ROOT/deploy/cpanel/part-views-check.php" "$L" "$F" "$([ "$ACTION" = partviewsfetch ] && echo fetch)" 2>&1 | tail -40
  ;;

chatbookingcheck)
  # Read-only: what the typed chat would answer in each shop when asked to book a repair.
  "$PHP" "$ROOT/deploy/cpanel/chat-booking-check.php" "$L" 2>&1 | tail -90
  ;;

localbookinglook|localbookingset|localbookingundo|localbookingtry)
  # One shop's postcode booking: look is read-only; set saves the ways and charges in the private control file after
  # keeping what was there; undo puts that copy back; try makes sample bookings that are always undone, with email off. Other shops are never touched.
  "$PHP" "$ROOT/deploy/cpanel/local-booking.php" "$L" "${ACTION#localbooking}" "$CTL/local-booking.json" 2>&1 | tail -70
  ;;

livecompare)
  # Read-only: live files against this release copy, and price page / website payment settings per shop. No keys or people.
  "$PHP" "$ROOT/deploy/cpanel/live-compare.php" "$L" "$ROOT" 2>&1 | tail -170
  ;;

exchangetest)
  # Our own practice Buy and Sell orders (made-up address): look, or cancel so their stock goes back.
  "$PHP" "$ROOT/deploy/cpanel/exchange-test-cancel.php" "$L" "$CTL/exchange-test.json" 2>&1 | tail -20
  ;;
socialcheck)
  # Shops' own social pages from the private checked list: looks only.
  "$PHP" "$ROOT/deploy/cpanel/social-links-load.php" "$L" "$CTL/social-links.json" - look 2>&1 | tail -40
  ;;
socialload)
  "$PHP" "$ROOT/deploy/cpanel/social-links-load.php" "$L" "$CTL/social-links.json" "$H/backups/social-links-before.json" apply 2>&1 | tail -40
  ;;
socialloadmore|socialundomore)
  # A second, smaller list with its own backup.
  "$PHP" "$ROOT/deploy/cpanel/social-links-load.php" "$L" "$CTL/social-links-more.json" "$H/backups/social-links-before-more.json" "$([ "$ACTION" = socialloadmore ] && echo apply || echo undo)" 2>&1 | tail -10
  ;;
socialundo)
  "$PHP" "$ROOT/deploy/cpanel/social-links-load.php" "$L" - "$H/backups/social-links-before.json" undo 2>&1 | tail -5
  ;;
crmlinkslook)
  "$PHP" "$ROOT/crm/client-links/load.php" "$H/soft-access-crm" "$CTL/social-links.json" look 2>&1 | tail -60
  ;;
crmlinksload)
  "$PHP" "$ROOT/crm/client-links/load.php" "$H/soft-access-crm" "$CTL/social-links.json" apply 2>&1 | tail -60
  ;;
crmlinkscheck|crmlinks)
  # A customer's Google profile and social pages in the CRM: one card on the customer's page and one new table.
  C=$H/soft-access-crm; A=$ROOT/crm/client-links; B=$H/backups/crm-links-$TS; M=database/migrations/2026_12_31_120000_create_client_links.php
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  [ "$ACTION" = crmlinkscheck ] && exit 0
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" routes resources/views/clients); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were (the new table stays, unused)"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  (cd "$C" && "$PHP" artisan migrate --force --no-ansi --path="$M") || undo "migration failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" | tee /dev/stderr | grep -q "CLIENTLINKS=works" || undo "page check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/clients" || undo "smoke failed"
  echo "CRMLINKS=ok"
  ;;
sociallook)
  # Read-only: addresses and kinds of social link per shop, then the CRM clients.
  "$PHP" "$ROOT/deploy/cpanel/social-look.php" "$L" 3 18 19 20 21 22 23 26 27 28 29 30 31 32 33 36 37 38 39 40 41 42 43 44 45 49 2>&1 | tail -40
  "$PHP" "$ROOT/crm/contacts/company-look.php" "$H/soft-access-crm" 2>&1 | tail -80 | cut -c1-150
  ;;
branchphone)
  # One branch phone, from the private control file: looks, or sets that one field.
  "$PHP" "$ROOT/deploy/cpanel/branch-phone.php" "$L" "$CTL/branch-phone.json" 2>&1 | tail -20
  ;;
chatfind)
  "$PHP" "$ROOT/deploy/cpanel/chat-find.php" "$L" "$CTL/chat-find.json" 2>&1 | tail -40
  ;;
supportmaillook)
  # Read-only: whether our own support mailbox's domain can send email. Changes nothing.
  "$PHP" "$ROOT/deploy/cpanel/mail-domain-look.php" "$L" repairagent.uk support 2>&1 | tail -40
  ;;

supportmailsend)
  # One approved email from our support mailbox, once, from the private control file.
  "$PHP" "$ROOT/deploy/cpanel/support-mail-send.php" "$L" repairagent.uk support "$HOME/ra-support-mail" "$CTL/support-mail.json" 2>&1 | tail -20
  ;;

supportmailonce)
  # One time, on the owner's yes: our own support mailbox and ONE test email from it. The password stays in a private folder.
  "$PHP" "$ROOT/deploy/cpanel/support-mail-once.php" "$L" repairagent.uk support "$HOME/ra-support-mail" "$CTL/support-mail-to" 2>&1 | tail -12
  ;;

repairwayscheck)
  # Read-only: repair booking ways and website chat each shop has on.
  "$PHP" "$ROOT/deploy/cpanel/repair-ways-check.php" "$L" 2>&1 | tail -70
  ;;

siteemptycheck)
  # Read-only: why Top Mobile Repair's new website shows nothing, beside two shops whose sites do show their prices.
  "$PHP" "$ROOT/deploy/cpanel/site-empty-check.php" "$L" 26 3 27 2>&1 | tail -90
  ;;

companydetails)
  # The company named on the Terms and Privacy pages, from a private file. Run only on the owner's yes; old values kept.
  "$PHP" "$ROOT/deploy/cpanel/company-details.php" "$L" "$HOME/ra-release-control/company-details.json" "$HOME/backups" 2>&1 | tail -20
  ;;

walletcheck)
  # Read-only: what each shop's website payment page offers today; never a key.
  "$PHP" "$ROOT/deploy/cpanel/wallet-check.php" "$L" 2>&1 | tail -40
  ;;

crmaskaicheck)
  "$PHP" "$ROOT/crm/ask-ai/install.php" "$H/soft-access-crm" --check
  "$PHP" "$SMOKE" "$H/soft-access-crm" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/"
  echo "caches: $(caches "$H/soft-access-crm")"
  [ -f "$H/soft-access-crm/app/Services/AskAi.php" ] && "$PHP" "$ROOT/crm/ask-ai/check.php" "$H/soft-access-crm"
  ;;

loginoff)
  # Switches one POS login off or back on, from a private file. Only with the owner's yes for that login. Deletes nothing.
  chmod 600 "$CTL/login-off.json"; "$PHP" "$ROOT/deploy/cpanel/login-off.php" "$H/repair-access" "$CTL/login-off.json"
  ;;

planprices)
  # Read-only: what the Plugins page can sell and which prices are missing.
  "$PHP" "$ROOT/deploy/cpanel/plan-price-check.php" "$H/repair-access"
  ;;

labspaylook|labspaypause|labspayback)
  # Shop 3 only, on the owner's yes 30 Dec 2026: online payment paused until its owner approves. "back" needs the owner's own yes.
  K="$H/backups/online-pay-shop3-before.json"; M=look
  if [ "$ACTION" = labspaypause ]; then M=pause; [ -e "$K" ] && { echo "STOPPED: already paused once, copy kept"; exit 0; }; fi
  [ "$ACTION" = labspayback ] && M=back
  "$PHP" "$ROOT/deploy/cpanel/online-pay-pause.php" "$L" 3 "$K" "$M" "owner asked: paused until the shop approves its test website" 2>&1 | tail -20
  ;;

onlinepaylook)
  # Read-only: which shops have online payment on. On/off only.
  "$PHP" "$ROOT/deploy/cpanel/online-pay-look.php" "$L" 2>&1 | tail -60
  ;;

shopdetailslook|shopdetailstry|shopdetailsset|shopdetailsundo)
  # Owner asked 31 Dec 2026: put right wrong or missing public shop details. Private list in the control folder.
  "$PHP" "$ROOT/deploy/cpanel/shop-details.php" "$L" "$CTL/shop-details.json" "${ACTION#shopdetails}" "$H/backups/shop-details" 2>&1 | tail -90
  ;;

shophourslook|shophoursset|shophoursundo)
  # Owner asked 31 Dec 2026: weekly hours and closed days for one branch without any.
  "$PHP" "$ROOT/deploy/cpanel/shop-hours.php" "$L" "$CTL/shop-hours.json" "${ACTION#shophours}" "$H/backups/shop-hours" 2>&1 | tail -30
  ;;

shoplogolook|shoplogoset|shoplogoundo)
  # Owner asked 31 Dec 2026: one shop's own logo into its Website settings. The private list holds the shop and the picture.
  "$PHP" "$ROOT/deploy/cpanel/shop-logo.php" "$L" "$CTL/shop-logo.json" "${ACTION#shoplogo}" "$H/backups/shop-logo" 2>&1 | tail -20
  ;;

addresslook|addresstry|addressapply|addressundo)
  # Owner asked 31 Dec 2026: one domain's two addresses go to the shop that owns them. look and try change nothing.
  "$PHP" "$ROOT/deploy/cpanel/address-to-shop.php" "$L" "$CTL/address-to-shop.json" "${ACTION#address}" "$H/backups/address-to-shop" 2>&1 | tail -40
  ;;

setuponelook|setuponerun)
  # Owner asked 31 Dec 2026: one domain's pos. and testweb. addresses. look changes nothing; run is one turn of the normal setup.
  "$PHP" "$ROOT/deploy/cpanel/setup-one.php" "$L" "$CTL/setup-one" "${ACTION#setupone}" 2>&1 | tail -40
  ;;

accessorytab)
  # Read-only: does Prices > Accessories open at every shop, and are the shops' own prices, names and stock the same as before.
  timeout 200 "$PHP" "$ROOT/deploy/cpanel/accessory-tab-check.php" "$L" 2>&1 | tail -70
  ;;

newshopslook)
  # Read-only: what is already there before shops or branches are added. The list is a private control file.
  "$PHP" "$ROOT/deploy/cpanel/new-shops-look.php" "$L" "$CTL/new-shops.json" 2>&1 | tail -90
  ;;

newshopsplan|newshopsset)
  # Owner, 30 Dec 2026: adds the shops and branches in a private list. plan changes nothing; set applies it. Emails nobody.
  M=plan; [ "$ACTION" = newshopsset ] && M=apply
  "$PHP" "$ROOT/deploy/cpanel/new-shops-set.php" "$L" "$CTL/new-shops-set.json" "$H/backups/new-shops-before-$TS.json" "$M" 2>&1 | tail -30
  ;;

testsiteslook)
  # Read-only: which shops' test websites exist and open.
  "$PHP" "$ROOT/deploy/cpanel/test-sites-look.php" "$L" 2>&1 | tail -90
  ;;

onlinepaypausecheck|onlinepaypause)
  # Owner, 30 Dec 2026: no online payment for the two shops without their own Stripe keys. Pay at Store stays on.
  M=look; [ "$ACTION" = onlinepaypause ] && M=pause
  "$PHP" "$ROOT/deploy/cpanel/online-pay-pause.php" "$L" 26,27 "$H/backups/online-pay-before-$TS.json" "$M" 2>&1 | tail -20
  ;;

typedrollout|typedrolloutkey)
  # Read-only: is Eva's key on paid use, and what each shop would get from the typed trial. No trial is started.
  timeout 150 "$PHP" "$ROOT/deploy/cpanel/typed-rollout-check.php" "$L" "$([ "$ACTION" = typedrolloutkey ] && echo key)" 2>&1 | tail -90
  ;;

typedtrialcheck)
  # The typed chat trial rehearsed on the test shop: settings changed in the script only, everything taken back.
  timeout 150 "$PHP" "$ROOT/deploy/cpanel/typed-trial-check.php" "$L" 2>&1 | tail -90
  ;;

ownerloginlook)
  # Read-only: owner logins of the shops in the private control file.
  "$PHP" "$ROOT/deploy/cpanel/owner-login-look.php" "$L" "$H/ra-release-control/owner-logins.json" 2>&1 | tail -80
  ;;

crmoneemaillook)
  # Read-only: one CRM client and its contacts, by the domain in the private control file.
  "$PHP" "$ROOT/crm/contacts/one-email-look.php" "$H/soft-access-crm" "$(tr -d ' \r\n' < "$H/ra-release-control/crm-one-domain")" 2>&1 | tail -30
  ;;

crmoneemailadd)
  # Adds one contact email to one CRM client from the private control file; overwrites nothing.
  "$PHP" "$ROOT/crm/contacts/one-email-add.php" "$H/soft-access-crm" "$H/ra-release-control/crm-one-email.json" 2>&1 | tail -20
  ;;

evatablescheck)
  # Read-only: Eva's own tables at shop 23, every section read and every form opened, nothing saved.
  "$PHP" "$ROOT/deploy/cpanel/eva-tables-check.php" "$L" 23 2>&1 | tail -60
  ;;
shopevalook)
  # Read-only: shop 23's Eva minutes, typed messages and which AI answers.
  "$PHP" "$ROOT/deploy/cpanel/shop-eva-look.php" "$L" 23 2>&1 | tail -60
  ;;

logintwosteplook)
  # Read-only: authenticator yes or no for shop 23's logins; never a key, code or address.
  "$PHP" "$ROOT/deploy/cpanel/login-two-step-look.php" "$L" 23 2>&1 | tail -40
  ;;

twostepwhen)
  # Read-only: whether two-step sign-in is asked for, and when it was last used; counts and times only.
  "$PHP" "$ROOT/deploy/cpanel/two-step-when.php" "$L" 2>&1 | tail -40
  ;;

ownerlogintry)
  # Signs in as the new owner login inside one database step and takes it back; sends nothing.
  "$PHP" "$ROOT/deploy/cpanel/owner-login-try.php" "$L" "$H/ra-release-control/owner-login-add.json" 2>&1 | tail -12
  ;;

ownerloginadd)
  # Adds a second owner login to one shop from the private control file; sends nothing.
  "$PHP" "$ROOT/deploy/cpanel/owner-login-add.php" "$L" "$H/ra-release-control/owner-login-add.json" 2>&1 | tail -20
  ;;

backupcompare)
  # Read-only: what differs between the newest two database backups, sizes only.
  "$PHP" "$ROOT/deploy/cpanel/db-copy-compare.php" "$H/backups" 2>&1 | tail -60
  ;;

storepaylook|storepayset|storepayundo)
  # Owner, 1 Jan 2027: Pay at Store for repairs at shop 39 only; online payments stay off.
  "$PHP" "$ROOT/deploy/cpanel/store-pay-on.php" "$L" 39 "$H/backups/store-pay-39.json" "${ACTION#storepay}" 2>&1 | tail -12
  ;;

sitepagevisits)
  # Read-only: counts and dates of visits to named pages of one website, from a private list. Never an address.
  timeout 280 "$PHP" "$ROOT/deploy/cpanel/site-page-visits.php" "$L" "$CTL/site-page-visits.json" 2>&1 | tail -400
  ;;

siteweblog)
  "$PHP" "$ROOT/deploy/cpanel/site-weblog.php" "$L" phonelabs.co.uk testweb.phonelabs.co.uk "2026-12-30 06:08:00" "2026-12-30 06:32:00" 2>&1 | tail -260
  ;;
siterawlog)
  # Read-only: the visit log behind the cPanel icon in WHM, only the booking lines of 30 Dec.
  timeout 100 "$PHP" "$ROOT/deploy/cpanel/site-rawlog.php" "$L" phonelabs.co.uk testweb.phonelabs.co.uk /shop-request.php "2026-12-30 05:55:00" "2026-12-30 08:10:00" 2>&1 | tail -90
  ;;
paytrace)
  # Read-only: shop 3 online bookings of 30 Dec and the log around a failed payment.
  timeout 70 "$PHP" "$ROOT/deploy/cpanel/pay-trace.php" "$L" 3 "2026-12-29 20:00:00" "2026-12-30 20:50:00" 2>&1 | tail -120
  ;;

aftertestweb)
  # Read-only check of the shops' test websites after a release.
  "$PHP" "$ROOT/deploy/cpanel/after-testweb-release.php" "$L" "2026-12-30 15:02:00" 2>&1 | tail -40
  ;;

publicsitelook)
  # Read-only: is our own domain ready for the public website, and what is there now.
  "$PHP" "$ROOT/deploy/cpanel/public-site-look.php" "$L" repairagent.uk 2>&1 | tail -60
  ;;

publicsite)
  # Owner, 30 Dec 2026: our public website on our own domain. Copies it there; the website it copies, POS, CRM, Super Admin, DNS and mailboxes are untouched.
  OUT="$H/backups/public-site-$TS"; mkdir -p "$OUT"
  "$PHP" "$ROOT/deploy/cpanel/public-site-copy.php" build "$PUB/site" "$OUT" repairagent.uk pos.phonelabsburnley.co.uk superadmin.phonelabsburnley.co.uk 2>&1 | tail -8
  [ "${PIPESTATUS[0]}" = 0 ] || { echo "FAIL: not built; nothing changed"; exit 1; }
  "$PHP" "$ROOT/deploy/cpanel/public-site-copy.php" put "$L" "$OUT" repairagent.uk 2>&1 | tail -40
  ;;

wrongnamecheck)
  # Read-only: whose name shows on shop 3's repairs, and is anything mixed with shop 19.
  "$PHP" "$ROOT/deploy/cpanel/wrong-name-check.php" "$H/repair-access" 3 19
  ;;

adslook)
  # Read-only: Google Ads set-up in the CRM and the POS, yes/no and counts.
  "$PHP" "$ROOT/crm/ads-setup/look.php" crm "$H/soft-access-crm"; "$PHP" "$ROOT/crm/ads-setup/look.php" pos "$H/repair-access"
  ;;

crmeyecheck|crmeye)
  # Show/hide eye on the CRM's password boxes: one script and one line in two layouts. Copies them first; goes back by itself if a page fails.
  C=$H/soft-access-crm; A=$ROOT/crm/password-eye; B=$H/backups/crm-eye-$TS
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  [ "$ACTION" = crmeyecheck ] && exit 0
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" resources/views) || { echo "FAIL: no backup; nothing changed"; exit 1; }
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz"); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's pages are back as they were"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  recache "$C" "$BEFORE"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/forgot-password" || undo "smoke failed"
  [ "$(curl -s -m 20 -o /dev/null -w '%{http_code}' https://crm.phonelabsburnley.co.uk/js/ra-eye.js)" = 200 ] || undo "the script can't be read"
  echo "backup: $B"; echo "CRMEYE=ok"
  ;;

crmphonecheck|crmphone)
  # Phone screens: bottom menu, quick buttons, Give a task. Only with the owner's yes. Backs up code and database first; goes back by itself if a check fails.
  C=$H/soft-access-crm; A=$ROOT/crm/phone; B=$H/backups/crm-phone-$TS; M=database/migrations/2026_12_30_120000_add_given_tasks.php
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  [ "$ACTION" = crmphonecheck ] && exit 0
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" app routes resources); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were (the two new columns stay, unused)"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  (cd "$C" && "$PHP" artisan migrate --force --no-ansi --path="$M") || undo "migration failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" | tee /dev/stderr | grep -q "PHONESCREENS=works" || undo "page check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/work" "crm.phonelabsburnley.co.uk|/css/phone.css" || undo "smoke failed"
  for u in css/phone.css fonts/inter.woff2; do [ "$(curl -s -m 20 -o /dev/null -w '%{http_code}' "https://crm.phonelabsburnley.co.uk/$u")" = 200 ] || undo "$u can't be read"; done
  echo "CRMPHONE=ok"
  ;;

crmstaffmailcheck)
  # Read-only: the CRM's way to the mail server, asked about a mailbox that doesn't exist.
  "$PHP" "$ROOT/crm/staff-page/mail-check.php" "$H/soft-access-crm"
  ;;

crmstaffpagecheck|crmstaffpage)
  # One staff member's page: permissions, login reset, second sign-in address, work mailbox. Asks the POS for mailboxes (RA_STAFF_MAILBOXES there). Backs up code and database first; goes back by itself if a check fails.
  C=$H/soft-access-crm; A=$ROOT/crm/staff-page; B=$H/backups/crm-staff-page-$TS; M=database/migrations/2026_12_30_110000_create_user_sign_in_emails.php
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  [ "$ACTION" = crmstaffpagecheck ] && exit 0
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" app/Http/Controllers routes resources/views/admin); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were (the new table stays, unused)"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  (cd "$C" && "$PHP" artisan migrate --force --no-ansi --path="$M") || undo "migration failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" | tee /dev/stderr | grep -q "STAFFPAGE=works" || undo "page check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/admin/users" "crm.phonelabsburnley.co.uk|/forgot-password" || undo "smoke failed"
  "$PHP" "$A/add-email.php" "$C" 1 naqi@repairagent.uk
  echo "CRMSTAFFPAGE=ok"
  ;;

crmcontactscheck|crmcontacts)
  # Contact roles, payment order and shared people on the client page. Backs up code and database first; goes back by itself if a check fails.
  C=$H/soft-access-crm; A=$ROOT/crm/contacts; B=$H/backups/crm-contacts-$TS; M=database/migrations/2026_12_30_100000_add_contact_roles.php
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  [ "$ACTION" = crmcontactscheck ] && exit 0
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" app/Models/Contact.php app/Models/Client.php app/Http/Controllers/ClientController.php routes resources/views/clients); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were (new columns stay, unused)"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  (cd "$C" && "$PHP" artisan migrate --force --no-ansi --path="$M") || undo "migration failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" | tee /dev/stderr | grep -q "CONTACTS=works" || undo "page check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/clients" "crm.phonelabsburnley.co.uk|/chat" || undo "smoke failed"
  echo "CRMCONTACTS=ok"
  ;;

crmaccesscheck|crmaccess)
  # Several emails, POS logins and "Who is contacting us?" in the CRM (crm/contacts). Installs with every switch off. Only with the owner's yes. Backs up code and database first; goes back by itself if a check fails.
  C=$H/soft-access-crm; A=$ROOT/crm/contacts; B=$H/backups/crm-access-$TS; M=database/migrations/2026_12_31_100000_add_other_emails_and_pos_logins.php
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  [ "$ACTION" = crmaccesscheck ] && exit 0
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" app routes resources); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were (three new tables stay, unused)"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  (cd "$C" && "$PHP" artisan migrate --force --no-ansi --path="$M") || undo "migration failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" | tee /dev/stderr | grep -q "CONTACTS=works" || undo "page check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/clients" "crm.phonelabsburnley.co.uk|/tickets" || undo "smoke failed"
  echo "CRMACCESS=ok"
  ;;

crmaccesslook)
  # Read-only: several emails and "Who is contacting us?" with the switches as they are. Everything is undone.
  "$PHP" "$ROOT/crm/contacts/look.php" "$H/soft-access-crm" 2>&1 | tail -30
  ;;

crmaccessset)
  # Switches of the above, one NAME=value a line in the control file crm-access-set. The CRM's settings file is kept and put back if a page fails.
  C=$H/soft-access-crm; F=$CTL/crm-access-set; B=$H/backups/crm-env-$TS; [ -s "$F" ] || { echo "FAIL: no control file"; exit 1; }
  grep -qvxE '(CRM_SEVERAL_EMAILS|CRM_POS_LOGINS|CRM_SUPPORT_WHO)=(true|false)|CRM_SUPPORT_MANAGERS=(limited|full)' "$F" && { echo "FAIL: a line is not allowed; nothing changed"; exit 1; }
  cp -p "$C/.env" "$B" && chmod 600 "$B" || { echo "FAIL: no copy; nothing changed"; exit 1; }
  BEFORE=$(caches "$C"); while IFS='=' read -r N V; do setenv "$N" "$V" "$C/.env"; echo "$N=$V"; done < "$F"
  recache "$C" "$BEFORE"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/clients" || { cp -p "$B" "$C/.env"; recache "$C" "$BEFORE"; echo "ROLLED_BACK: smoke failed; the settings are back as they were"; exit 1; }
  rm -f "$F"; echo "CRMACCESSSET=ok"
  ;;

crmnameslook|crmnames)
  # Corrects people's names on client records from a private file. crmnameslook changes nothing; crmnames backs up the two tables first.
  C=$H/soft-access-crm; F=$CTL/crm-names.json; chmod 600 "$F"; W=
  if [ "$ACTION" = crmnames ]; then
    B=$H/backups/crm-names-$TS.sql.gz; mycnf "$C/.env" "$H/.crmrel.cnf"
    mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --no-tablespaces "$(envget DB_DATABASE "$C/.env")" contacts clients pos_mappings | gzip > "$B"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"; chmod 600 "$B"
    [ "$rc" = 0 ] && gzip -t "$B" || { echo "FAIL: no backup; nothing changed"; exit 1; }; echo "backup: $B"; W=apply
  fi
  "$PHP" "$ROOT/crm/contacts/names.php" "$C" "$F" $W
  ;;

crmcompanycheck|crmcompany)
  # Company details into empty places on client records, from a private file. crmcompanycheck saves nothing; crmcompany backs up first.
  C=$H/soft-access-crm; F=$CTL/crm-company.json; chmod 600 "$F"; W=
  if [ "$ACTION" = crmcompany ]; then
    B=$H/backups/crm-company-$TS.sql.gz; mycnf "$C/.env" "$H/.crmrel.cnf"
    mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --no-tablespaces "$(envget DB_DATABASE "$C/.env")" clients client_branches contacts pos_mappings | gzip > "$B"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
    [ "$rc" = 0 ] && gzip -t "$B" && chmod 600 "$B" || { echo "FAIL: no backup; nothing changed"; exit 1; }; echo "backup: $B"; W=apply
  fi
  "$PHP" "$ROOT/crm/contacts/company-fill.php" "$C" "$F" $W
  ;;
crmcompanylook)
  # Read-only: what each client already holds.
  "$PHP" "$ROOT/crm/contacts/company-look.php" "$H/soft-access-crm" 2>&1 | tail -80
  ;;
crmcontactslook|crmcontactsload)
  # The shops' own phone, email and website, and each person's role, from two private files.
  C=$H/soft-access-crm; chmod 600 "$CTL/crm-clients.json" "$CTL/crm-people.json"
  "$PHP" "$ROOT/crm/contacts/people-load.php" "$C" "$CTL/crm-clients.json" "$CTL/crm-people.json" "$([ "$ACTION" = crmcontactsload ] && echo apply)"
  ;;

crmclientsverify)
  # Read-only: the loaded customers against the private file, and their pages as the employee sees them.
  "$PHP" "$ROOT/crm/logins/clients-check.php" "$H/soft-access-crm" "$CTL/crm-clients.json" 21 2>&1 | tail -40
  ;;

crmclientscheck|crmclientsfew|crmclientsrest)
  # Existing customers into the CRM from a private file (owner's request, 30 Dec 2026): look, three first, then the rest.
  C=$H/soft-access-crm; J=$CTL/crm-clients.json; A=$ROOT/crm/logins/clients-load.php; B=$H/backups/crm-clients-$TS; chmod 600 "$J"
  "$PHP" "$A" "$C" "$J" check | tee /dev/stderr | grep -q "CLIENTS=ok" || { echo "FAIL: nothing changed"; exit 1; }
  [ "$ACTION" = crmclientscheck ] && exit 0
  mkdir -p "$B" && chmod 700 "$B"; mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  "$PHP" "$A" "$C" "$J" "$([ "$ACTION" = crmclientsfew ] && echo 3 || echo 99)"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/clients"
  ;;

crmshopslook)
  # Read-only: shop ids and names, to link CRM clients to the right POS.
  "$PHP" "$ROOT/crm/logins/shops-look.php" "$L" 2>&1 | tail -70
  ;;

crmpeoplelook)
  # Read-only: CRM people, roles, clients and POS links. Emails are masked.
  "$PHP" "$ROOT/crm/logins/look.php" "$H/soft-access-crm" "$CTL/crm-logins.json" 2>&1 | tail -90
  ;;

crmpeoplecheck|crmpeople)
  # Owner's request, 30 Dec 2026: two staff mailboxes, the owner's own sign-in address with a reset link, one employee's address and access.
  C=$H/soft-access-crm; J=$CTL/crm-logins.json; A=$ROOT/crm/logins; B=$H/backups/crm-people-$TS
  "$PHP" "$A/people.php" "$C" "$J" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  [ "$ACTION" = crmpeoplecheck ] && exit 0
  mkdir -p "$B" && chmod 700 "$B" && cp -p "$C/config/crm.php" "$C/app/Models/Client.php" "$B/" || { echo "FAIL: no backup; nothing changed"; exit 1; }
  mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  "$PHP" "$A/mailboxes.php" "$L" repairagent.uk "$H/ra-staff-mail" "$J" | tee /dev/stderr | grep -q "MAILBOXES=ok" || { echo "FAIL: mailboxes; sign-ins not changed"; exit 1; }
  BEFORE=$(caches "$C")
  "$PHP" "$A/people.php" "$C" "$J"; rc=$?
  recache "$C" "$BEFORE"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" || { cp -p "$B/crm.php" "$C/config/crm.php"; cp -p "$B/Client.php" "$C/app/Models/Client.php"; recache "$C" "$BEFORE"; echo "ROLLED_BACK: smoke failed; the two files are back as they were"; exit 1; }
  [ "$rc" = 0 ] && echo "CRMPEOPLE=ok"
  ;;

crmadsinvitecheck|crmadsinvite)
  # One CRM person with the Google Ads setup role only. Name and email come from a private file the owner's request fills in.
  C=$H/soft-access-crm; I=$H/ra-release-control/crm-invite; [ -s "$I" ] || { echo "FAIL: no invite file"; exit 1; }
  if [ "$ACTION" = crmadsinvitecheck ]; then "$PHP" "$ROOT/crm/ads-setup/invite.php" "$C" "$I" --check; exit; fi
  B=$H/backups/crm-config-$TS.php; cp -p "$C/config/crm.php" "$B" && chmod 600 "$B" || { echo "FAIL: no backup"; exit 1; }
  BEFORE=$(caches "$C")
  "$PHP" "$ROOT/crm/ads-setup/invite.php" "$C" "$I"; rc=$?
  recache "$C" "$BEFORE"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" || { cp -p "$B" "$C/config/crm.php"; recache "$C" "$BEFORE"; echo "ROLLED_BACK: smoke failed; settings file is back as it was"; exit 1; }
  rm -f "$I"; [ "$rc" = 0 ] && echo "CRMADSINVITE=ok"
  ;;
crmmobilecheck)
  C=$H/soft-access-crm; A=$ROOT/crm/mobile-staff
  "$PHP" "$A/install.php" "$C" --check
  [ -f "$C/app/Http/Controllers/Api/MobileStaffController.php" ] && "$PHP" "$A/check.php" "$C"
  true
  ;;
crmmobile)
  C=$H/soft-access-crm; A=$ROOT/crm/mobile-staff; B=$H/backups/crm-mobile-$TS; M=database/migrations/2026_12_10_120000_create_crm_mobile_tokens.php
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" routes app/Http/Controllers/Api); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  (cd "$C" && "$PHP" artisan migrate --force --no-ansi --path="$M") || undo "migration failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" | tee /dev/stderr | grep -q "CRMMOBILE=works" || undo "app check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/ask-ai" "crm.phonelabsburnley.co.uk|/chat" || undo "smoke failed"
  echo "CRMMOBILE=ok"
  ;;
crmevacheck)
  C=$H/soft-access-crm; "$PHP" "$ROOT/crm/eva-training/install.php" "$C" --check; "$PHP" "$ROOT/crm/eva-training/check.php" "$C"
  ;;
crmbankcheck)
  # Read-only: is the real CRM ready for the Bank payments page? Counts only.
  C=$H/soft-access-crm; "$PHP" "$ROOT/crm/bank-payments/install.php" "$C" --check
  cat > /tmp/crmbank.$$.php <<'P'
<?php require $argv[1].'/vendor/autoload.php'; $a=require $argv[1].'/bootstrap/app.php'; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{User,PosInstallation};
$p=PosInstallation::where('active',true)->where('base_url','!=','')->orderBy('id')->first(); echo 'POS link: '.($p?'yes':'NO').'; can.crm middleware: '.(isset(app('router')->getMiddleware()['can.crm'])?'yes':'NO')."\n";
foreach (User::where('status','active')->orderBy('id')->get() as $u) if ($u->can_('finance.manage')||$u->can_('finance.authorise')) echo 'may answer: person '.$u->id."\n";
P
  "$PHP" /tmp/crmbank.$$.php "$C"; rm -f /tmp/crmbank.$$.php
  ;;
crmbank)
  # No database change: the payments live in the POS.
  C=$H/soft-access-crm; A=$ROOT/crm/bank-payments; B=$H/backups/crm-bank-$TS
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) && chmod 600 "$B/code.tgz" || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" routes resources/views/layout.blade.php); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" | tee /dev/stderr | grep -q "BANKPAYMENTS=works" || undo "page check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/bank-payments" "crm.phonelabsburnley.co.uk|/chat" || undo "smoke failed"
  echo "CRMBANK=ok"
  ;;
crmeva)
  # No database change: the lessons live in the POS.
  C=$H/soft-access-crm; A=$ROOT/crm/eva-training; B=$H/backups/crm-eva-$TS
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) && chmod 600 "$B/code.tgz" || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" routes resources/views/layout.blade.php); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" | tee /dev/stderr | grep -q "EVATRAINING=works" || undo "page check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/eva-training" "crm.phonelabsburnley.co.uk|/chat" || undo "smoke failed"
  echo "CRMEVA=ok"
  ;;
playreviewer|playreviewerrenew|playreviewerclose)
  # Sample shop and login for the app store reviewer. The login goes to a private file for the owner; nothing secret is printed.
  D=$H/ra-play-review
  if [ "$ACTION" = playreviewerclose ]; then (cd "$L" && "$PHP" artisan ra:play-reviewer --remove --apply --no-ansi 2>&1 | tail -3); rm -f "$D/reviewer-login.txt"; exit 0; fi
  (umask 077; mkdir -p "$D")
  if [ "$ACTION" = playreviewerrenew ]; then
    # New password and one lasting code for the same sample login. The old file only goes once the new one is made.
    rm -f "$D/new.txt"; (cd "$L" && "$PHP" artisan ra:play-reviewer --file="$D/new.txt" --renew --apply --no-ansi 2>&1 | tail -3)
    [ -s "$D/new.txt" ] && mv -f "$D/new.txt" "$D/reviewer-login.txt" && echo REVIEWER=renewed
    ls -l "$D" | awk 'NR>1{print $1,$5,$9}'; exit 0
  fi
  (cd "$L" && "$PHP" artisan ra:play-reviewer --file="$D/reviewer-login.txt" --apply --no-ansi 2>&1 | tail -4)
  ls -l "$D" | awk 'NR>1{print $1,$5,$9}'
  ;;
testcopiesaddcheck|testcopiesadd)
  # Later old-POS changes (one return, one open delivery) into shop 19's test copies, once only. add: the whole database is backed up first.
  D=$H/ra-test-copies/changes-20261230.json; [ -s "$D" ] || { echo "FAIL: no data file"; exit 1; }; chmod 600 "$D"
  if [ "$ACTION" = testcopiesadd ]; then
    umask 077; B="$H/backups/pos-before-test-copies-$(date +%Y%m%d-%H%M%S).sql.gz"
    printf '[client]\nhost=%s\nuser=%s\npassword="%s"\n' "$(envget DB_HOST "$L/.env")" "$(envget DB_USERNAME "$L/.env")" "$(envget DB_PASSWORD "$L/.env")" > "$H/.rarel.cnf"
    mysqldump --defaults-extra-file="$H/.rarel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$L/.env")" | gzip > "$B"; rc=${PIPESTATUS[0]}; rm -f "$H/.rarel.cnf"
    [ "$rc" = 0 ] && gzip -t "$B" && [ "$(stat -c %s "$B")" -gt 500000 ] || { echo "FAIL: backup"; exit 1; }; echo "backup $B $(du -h "$B" | cut -f1)"
    "$PHP" "$ROOT/deploy/cpanel/test-copies-add.php" "$L" 19 load "$D" 2>&1 | tail -70
  else "$PHP" "$ROOT/deploy/cpanel/test-copies-add.php" "$L" 19 check "$D" 2>&1 | tail -70; fi
  ;;

testcopiesshow|testcopieslook|testcopiesmake|testcopiesaddresses|testcopiesloadcheck|testcopiesload|testcopiesrenew|testcopiesoff)
  # Test copies of shop 19's POS on its own domain (owner, 29 Dec 2026). They can't message anyone or take a card. The logins go to a private file, never printed.
  D=$H/ra-test-copies; STEP=${ACTION#testcopies}; umask 077; mkdir -p "$D"; [ -e "$D/old-records.json" ] && chmod 600 "$D/old-records.json"
  F=$D/logins.txt; [ "$STEP" = make ] && [ -e "$F" ] && F=$D/logins-pos.txt; [ "$STEP" = renew ] && { F=$D/new.txt; rm -f "$F"; }
  (cd "$L" && "$PHP" artisan ra:test-copies "$STEP" --from=19 --file="$F" --data="$D/old-records.json" --no-ansi 2>&1 | tail -75)
  [ "$STEP" = renew ] && [ -s "$F" ] && mv -f "$F" "$D/logins.txt" && rm -f "$D/logins-pos.txt"
  ls -l "$D" | awk 'NR>1{print $1,$5,$9}'
  ;;
uploadkey)
  # Makes the Google Play upload key on the owner's own hosting, once. Never prints the key or its password, only the public fingerprint.
  K=$H/ra-upload-key
  [ -e "$K" ] && { echo "UPLOADKEY=already there"; openssl x509 -in "$K/certificate.pem" -noout -fingerprint -sha256; exit 0; }
  umask 077; mkdir "$K" && cd "$K" || { echo "FAIL: no folder"; exit 1; }
  openssl rand -hex 24 | tr -d '\n' > ANDROID_KEYSTORE_PASSWORD.txt
  openssl req -x509 -newkey rsa:4096 -sha256 -days 10950 -nodes -subj "/CN=Repair Access upload key" -keyout .k.pem -out certificate.pem 2>/dev/null \
    && openssl pkcs12 -export -name upload -inkey .k.pem -in certificate.pem -out .k.p12 -passout file:ANDROID_KEYSTORE_PASSWORD.txt \
    && openssl pkcs12 -in .k.p12 -passin file:ANDROID_KEYSTORE_PASSWORD.txt -noout 2>/dev/null && base64 -w0 .k.p12 > ANDROID_KEYSTORE_BASE64.txt
  rc=$?; rm -f .k.pem .k.p12
  [ "$rc" = 0 ] && [ -s ANDROID_KEYSTORE_BASE64.txt ] || { cd "$H"; rm -rf "$K"; echo "FAIL: key not made"; exit 1; }
  openssl x509 -in certificate.pem -noout -fingerprint -sha256 -enddate
  echo "UPLOADKEY=made; files: $(ls "$K" | tr '\n' ' ')"
  ;;
crmaskai)
  C=$H/soft-access-crm; A=$ROOT/crm/ask-ai; B=$H/backups/crm-askai-$TS; M=database/migrations/2026_12_22_140000_create_ask_ai_tables.php
  "$PHP" "$A/install.php" "$C" --check | tee /dev/stderr | grep -q "CHECK=ok" || { echo "FAIL: nothing changed"; exit 1; }
  mkdir -p "$B" && chmod 700 "$B" && (cd "$C" && tar czf "$B/code.tgz" app routes resources database config bootstrap/app.php bootstrap/providers.php) || { echo "FAIL: no code backup; nothing changed"; exit 1; }
  mycnf "$C/.env" "$H/.crmrel.cnf"
  mysqldump --defaults-extra-file="$H/.crmrel.cnf" --single-transaction --quick --no-tablespaces "$(envget DB_DATABASE "$C/.env")" | gzip > "$B/db.sql.gz"; rc=${PIPESTATUS[0]}; rm -f "$H/.crmrel.cnf"
  chmod 600 "$B"/*; [ "$rc" = 0 ] && gzip -t "$B/db.sql.gz" || { echo "FAIL: no database backup; nothing changed"; exit 1; }
  echo "backup: $B ($(du -sh "$B" | cut -f1))"
  BEFORE=$(caches "$C")
  undo() { (cd "$C" && tar xzf "$B/code.tgz" routes resources/views/layout.blade.php); recache "$C" "$BEFORE"; echo "ROLLED_BACK: $1; the CRM's own files are back as they were"; exit 1; }
  "$PHP" "$A/install.php" "$C" | tee /dev/stderr | grep -q "INSTALLED=ok" || undo "install failed"
  (cd "$C" && "$PHP" artisan migrate --force --no-ansi --path="$M") || undo "migration failed"
  recache "$C" "$BEFORE"
  "$PHP" "$A/check.php" "$C" on | tee /dev/stderr | grep -q "CRMPAGES=ok" || undo "page check failed"
  smoke "$C" "crm.phonelabsburnley.co.uk|/login" "crm.phonelabsburnley.co.uk|/" "crm.phonelabsburnley.co.uk|/ask-ai" "crm.phonelabsburnley.co.uk|/chat" || undo "smoke failed"
  echo "CRMASKAI=ok"
  ;;

crmaskaikey)
  FP=$(tr -dc 'a-f0-9' < "$CTL/crmaskai-fingerprint" 2>/dev/null); rm -f "$CTL/crmaskai-fingerprint"
  echo "$FP" | grep -qxE '[a-f0-9]{64}' || { echo "FAIL: no fingerprint of 64 letters and numbers; nothing changed"; exit 1; }
  FP=$FP "$PHP" "$ROOT/crm/ask-ai/check.php" "$H/soft-access-crm" key
  ;;

chatcheck|chattest|chatanswercheck)
  "$PHP" "$ROOT/deploy/cpanel/chat-check.php" "$L" $(case "$ACTION" in chattest) echo test;; chatanswercheck) echo answer;; esac) 2>&1 | tail -60
  ;;

*) echo "unknown action: $ACTION";;
esac
echo "END $(date -u '+%F %T') UTC"
