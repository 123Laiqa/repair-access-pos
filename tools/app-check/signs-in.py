#!/usr/bin/env python3
"""Signs in on the emulated phone, against a practice POS with made-up shops, and opens each tab.
usage: signs-in.py <https address of the practice POS> <app id> <the test certificate>   (called by opens.sh)"""
import subprocess, sys, re, time
from phone import *
POS, PKG, CA = sys.argv[1:4]
if not re.match(r'https://10\.0\.2\.2:\d+$', POS): sys.exit('Practice POS on this machine only.')

def open_address():
    # A tap while the opening picture is still fading away is lost, so look whether it worked.
    for i in range(4):
        time.sleep(2); tap('different POS address', wait=5)
        if find('https://pos', 6) is not None or len([n for n in nodes() if n.get('class') == 'android.widget.EditText']) == 3: return ok(f'other POS address opens (tap {i + 1})', True)
    ok('other POS address opens', False)
def sign_in(email, skips=False):
    adb('shell', 'pm', 'clear', PKG); adb('shell', 'am', 'start', '-n', PKG + '/.MainActivity')
    ok('sign-in screen', find('Welcome back', 60) is not None); open_address(); fill(0, POS); fill(1, email); fill(2, 'test-password-123456'); tap('^ ?Continue|Continue$')
    if skips: return
    ok('password accepted for ' + email, find('Enter your code') is not None)
    fill(0, fresh_code()); tap('^ ?Sign in *(Sign in)?$', last=True)

trust(CA)

# The start picture: a few quick looks while a cold app starts.
adb('shell', 'am', 'force-stop', PKG); time.sleep(2); subprocess.Popen(['adb', 'shell', 'am', 'start', '-n', PKG + '/.MainActivity'], stdout=subprocess.DEVNULL)
for i in range(4): picture(f'start-{i}')
ok('the privacy policy link is on the sign-in screen', find('Privacy policy', 60) is not None)
sign_in('owner@parts.example.test')
ok('the parts dashboard opens', find('Hello, Sample') is not None); ok('it says practice copy', find('Practice copy', 5) is not None); time.sleep(2); picture('parts-home')
for tab, seen in [('Orders', 'SAMPLE-'), ('Approvals', 'Sample Lantern'), ('Prices', 'iPhone'), ('Menu', 'Support tickets')]:
    tap(rf'^ ?{tab}|{tab}(, \d+ waiting)?$', last=True); ok(f'{tab} opens', find(seen, 25) is not None); picture('parts-' + tab.lower())
tap('^ ?Eva|Eva ?$', last=False); ok('Eva opens there too, look only', find('Look only: Eva', 20) is not None and find('Pick a job', 60) is not None); picture('parts-eva')
sign_in('owner@fix.example.test')
ok('an ordinary shop gets the everyday view', find('Ready to collect') is not None and find('Practice copy', 3) is None); time.sleep(2); picture('shop-home')
ok('a POS page opens inside the app', tap('^ ?Customers', wait=10) and find('Add customer', 60) is not None); picture('shop-page')
adb('shell', 'input', 'keyevent', '4'); ok('and goes back', find('Ready to collect', 20) is not None)
tap('^ ?Eva|Eva ?$', last=False); ok('Eva and the AI view open', find('Pick a job', 60) is not None); time.sleep(2); picture('shop-eva')
ok('there is a way to report what she says', find('Report something Eva said', 10) is not None)
ok('she can be called', tap('Call Eva', wait=15)); ok('the phone asks for the microphone', find('record audio', 20) is not None); picture('shop-mic')
tap('While using the app', wait=8); ok('the call goes on after the question', find("Eva isn.t available", 25) is not None); ok('and the app stays open', bool(adb('shell', 'pidof', PKG).strip())); picture('shop-eva-call')
tap('Classic view'); ok('back to classic view', find('Ready to collect', 20) is not None)
for tab in ['Repairs', 'Account', 'Stock']:
    if tap(rf'^ ?{tab} *({tab})?$', wait=6, last=True): time.sleep(3); ok(f'{tab}: still open', bool(adb('shell', 'pidof', PKG).strip())); picture('shop-' + tab.lower())
tap('Scan barcode', wait=6); time.sleep(5); ok('the barcode camera does not close the app', bool(adb('shell', 'pidof', PKG).strip())); picture('shop-camera')
# The phone trader's own view: a phone's record, the camera, a sale on the shop's own till rules, a POS page.
sign_in('owner@trade.example.test')
ok('the trader view opens', find('Quick links') is not None and find('Bulk return', 5) is not None); time.sleep(2); picture('trade-home')
ok('Eva opens from the trader view', tap('^ ?Eva|Eva ?$', wait=10) and find('Pick a job', 60) is not None); picture('trade-eva'); tap('Classic view'); ok('and goes back', find('Quick links', 20) is not None)
ok('stock by model', tap('^ ?Stock *(Stock)?$', wait=10, last=True) and tap('Apple iPhone 13 128GB', wait=25)); picture('trade-stock')
ok('a phone opens', tap('350000010000012', wait=25) and find('What happened to it', 25) is not None); picture('trade-phone')
ok('the sale opens', tap('^ ?Sell *(Sell)?$', wait=10, last=True) and find('Nothing scanned yet', 25) is not None); picture('trade-sell')
adb('shell', 'pm', 'grant', PKG, 'android.permission.CAMERA')
ok('the camera opens', tap('^ ?Scan phones *(Scan phones)?$', wait=10) and find('Paste', 15) is not None); time.sleep(6); ok('the camera does not close the app', bool(adb('shell', 'pidof', PKG).strip())); picture('trade-camera')
adb('shell', 'input', 'keyevent', '4'); ok('back closes the camera', find('Nothing scanned yet', 15) is not None)
box = [i for i, n in enumerate([n for n in nodes() if n.get('class') == 'android.widget.EditText']) if 'IMEI' in words(n)]
fill(box[0] if box else 0, '350000010000020'); tap('^ ?Add *(Add)?$', wait=10); ok('a typed IMEI is found', find('1 item', 20) is not None); picture('trade-list')
ok('the money sheet', tap('Confirm amount', wait=10) and find('Take the money', 15) is not None); picture('trade-money')
ok('the sale saves', tap('^ ?Create sale', wait=10) and find('Sale saved', 30) is not None); picture('trade-saved')
ok('the invoice page opens inside the app', tap('^ ?Receipt', wait=10) and find('350000010000020', 60) is not None); picture('trade-receipt')
adb('shell', 'input', 'keyevent', '4'); ok('and goes back', find('Start another sale', 20) is not None)
# An owner with no authenticator: three skips, one for each sign-in, then refused.
for left in ['3 skips', '2 skips', '1 skip']:
    sign_in('new@fix.example.test', skips=True)
    ok(f'the skip screen says {left} left', find(f'You have {left} left') is not None); picture('skip-' + left[0])
    ok('skipping signs in', tap('^ ?Skip for now', wait=10) and find('Ready to collect', 40) is not None)
    if left == '3 skips': ok('a POS page opens after a skip', tap('^ ?Customers', wait=10) and find('Add customer', 60) is not None); picture('skip-page')
sign_in('new@fix.example.test', skips=True); ok('the fourth sign-in needs the authenticator', find('used all three skips') is not None and find('Skip for now', 3) is None); picture('skip-none')
for role in ['cashier', 'technician']:
    sign_in(role + '@fix.example.test'); ok(role + ': their own app opens', find('^ ?Repairs', 30) is not None); time.sleep(2); picture(role + '-home')
    for tab in ['Repairs', 'Stock', 'Account']:
        ok(f'{role}: {tab} opens', tap(rf'^ ?{tab} *({tab})?$', wait=15, last=True) and not tap('Try again', wait=1) and bool(adb('shell', 'pidof', PKG).strip())); time.sleep(2); picture(f'{role}-{tab.lower()}')
        if tab == 'Stock': fill(0, 'Sample'); tap('^ ?Search *(Search)?$'); ok(f'{role}: stock shows the phone', find('Sample Phone X', 15) is not None)
    ok(role + ': no Eva', find(r'\bEva\b|AI view', 3) is None)
    ok(role + ': can sign out', find('Sign out', 15) is not None)
    ok(role + ': the privacy policy link is on the account screen', find('Privacy policy', 5) is not None or (adb('shell', 'input', 'swipe', '500', '1500', '500', '400') is not None and find('Privacy policy', 10) is not None))
asks = adb('shell', 'dumpsys', 'package', PKG); asks = asks[asks.find('requested permissions:'):asks.find('install permissions:')]
ok('the installed app asks for the camera and the microphone, and not for Bluetooth, location, NFC or phone state', 'CAMERA' in asks and 'RECORD_AUDIO' in asks and not re.search(r'BLUETOOTH|_LOCATION|\.NFC|PHONE_STATE', asks)); print(asks)
finish(PKG)
