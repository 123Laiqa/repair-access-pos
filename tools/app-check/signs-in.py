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
def sign_in(email):
    adb('shell', 'pm', 'clear', PKG); adb('shell', 'am', 'start', '-n', PKG + '/.MainActivity')
    ok('sign-in screen', find('Welcome back', 60) is not None); open_address(); fill(0, POS); fill(1, email); fill(2, 'test-password-123456'); tap('^ ?Continue|Continue$')
    ok('password accepted for ' + email, find('Enter your code') is not None)
    fill(0, fresh_code()); tap('^ ?Sign in *(Sign in)?$', last=True)

trust(CA)

# The start picture: a few quick looks while a cold app starts.
adb('shell', 'am', 'force-stop', PKG); time.sleep(2); subprocess.Popen(['adb', 'shell', 'am', 'start', '-n', PKG + '/.MainActivity'], stdout=subprocess.DEVNULL)
for i in range(4): picture(f'start-{i}')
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
ok('she can be called', tap('Call Eva', wait=15)); ok('the phone asks for the microphone', find('record audio', 20) is not None); picture('shop-mic')
tap('While using the app', wait=8); ok('the call goes on after the question', find("Eva isn.t available", 25) is not None); ok('and the app stays open', bool(adb('shell', 'pidof', PKG).strip())); picture('shop-eva-call')
tap('Classic view'); ok('back to classic view', find('Ready to collect', 20) is not None)
for tab in ['Repairs', 'Account', 'Stock']:
    if tap(rf'^ ?{tab} *({tab})?$', wait=6, last=True): time.sleep(3); ok(f'{tab}: still open', bool(adb('shell', 'pidof', PKG).strip())); picture('shop-' + tab.lower())
tap('Scan barcode', wait=6); time.sleep(5); ok('the barcode camera does not close the app', bool(adb('shell', 'pidof', PKG).strip())); picture('shop-camera')
for role in ['cashier', 'technician']:
    sign_in(role + '@fix.example.test'); ok(role + ': their own app opens', find('^ ?Repairs', 30) is not None); time.sleep(2); picture(role + '-home')
    for tab in ['Repairs', 'Stock', 'Account']:
        ok(f'{role}: {tab} opens', tap(rf'^ ?{tab} *({tab})?$', wait=15, last=True) and not tap('Try again', wait=1) and bool(adb('shell', 'pidof', PKG).strip())); time.sleep(2); picture(f'{role}-{tab.lower()}')
        if tab == 'Stock': fill(0, 'Sample'); tap('^ ?Search *(Search)?$'); ok(f'{role}: stock shows the phone', find('Sample Phone X', 15) is not None)
    ok(role + ': can sign out', find('Sign out', 15) is not None)
finish(PKG)
