#!/usr/bin/env python3
"""Takes full-size pictures of the app for its store page, on the emulated phone, against a practice POS with one made-up shop.
usage: store-pictures.py <https address of the practice POS> <app id> <the test certificate>   (called by opens.sh)"""
import base64, hashlib, hmac, os, re, struct, subprocess, sys, time
import xml.etree.ElementTree as ET
POS, PKG, CA = sys.argv[1:4]; SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'; bad = 0
if not re.match(r'https://10\.0\.2\.2:\d+$', POS): sys.exit('Practice POS on this machine only.')

def adb(*a, t=60):
    try: return subprocess.run(['adb', *a], capture_output=True, timeout=t).stdout.decode('utf8', 'replace')
    except subprocess.TimeoutExpired: return ''
def nodes():
    adb('shell', 'uiautomator dump /sdcard/w.xml', t=25); x = adb('exec-out', 'cat', '/sdcard/w.xml')
    try: return list(ET.fromstring(x[x.index('<?xml'):x.rindex('>') + 1]).iter('node'))
    except Exception: return []
words = lambda n: (n.get('text') or '') + ' ' + (n.get('content-desc') or '')
def find(t, wait=40, last=False):
    end = time.time() + wait
    while time.time() < end:
        m = [n for n in nodes() if re.search(t, words(n), re.I)]
        if m: return m[-1 if last else 0]
        time.sleep(1)
def press(n):
    a, b, c, d = map(int, re.findall(r'\d+', n.get('bounds'))); adb('shell', 'input', 'tap', str((a + c) // 2), str((b + d) // 2)); time.sleep(1.2)
def tap(t, **k):
    n = find(t, **k)
    if n is None: return False
    press(n); return True
def ok(name, x):
    global bad
    if not x: bad += 1; print('  on screen:', '|'.join(sorted({words(n).strip() for n in nodes()} - {''}))[:900])
    print(('ok   ' if x else '::error::FAIL ') + name, flush=True)
def fill(i, value):
    box = [n for n in nodes() if n.get('class') == 'android.widget.EditText']
    if i >= len(box): return ok(f'box {i} is there', False)
    press(box[i]); adb('shell', 'input', 'keyevent', 'KEYCODE_MOVE_END'); adb('shell', 'input keyevent ' + ' '.join(['67'] * 60)); adb('shell', 'input', 'text', value); adb('shell', 'input', 'keyevent', '111'); time.sleep(1)
def code():
    k = base64.b32decode(SECRET); h = hmac.new(k, struct.pack('>Q', int(time.time()) // 30), hashlib.sha1).digest(); o = h[19] & 15
    return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 10**6)
def picture(name):
    # In pieces, because one very long line in a log may be cut.
    time.sleep(3); x = base64.b64encode(subprocess.run(['adb', 'exec-out', 'screencap', '-p'], capture_output=True).stdout).decode()
    for i in range(0, len(x), 16000): print('PIECE', name, i // 16000, x[i:i + 16000])
    print('picture', name, flush=True)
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
    while time.time() % 30 > 18 or int(time.time()) // 30 == sign_in.used: time.sleep(1) # a code works once
    sign_in.used = int(time.time()) // 30; fill(0, code()); tap('^ ?Sign in *(Sign in)?$', last=True)
sign_in.used = 0

# The phone must trust the practice POS's own certificate: put it with the phone's other ones (emulated phone only).
h = subprocess.run(['openssl', 'x509', '-inform', 'PEM', '-subject_hash_old', '-noout', '-in', CA], capture_output=True, text=True).stdout.strip()
adb('root'); time.sleep(3); adb('wait-for-device'); adb('push', CA, f'/data/local/tmp/{h}.0')
D = '/system/etc/security/cacerts'
print(adb('shell', f'mkdir -p /data/local/tmp/c && cp {D}/* /data/local/tmp/c/ && mount -t tmpfs tmpfs {D} && mv /data/local/tmp/c/* {D}/ && mv /data/local/tmp/{h}.0 {D}/ && chown root:root {D}/* && chmod 644 {D}/* && chcon u:object_r:system_file:s0 {D}/* && ls {D} | wc -l'))


def swipe(): adb('shell', 'input', 'swipe', '540', '1450', '540', '750', '500'); time.sleep(2)
# A tidy bar at the top: a fixed time, full battery, no alerts.
adb('shell', 'settings', 'put', 'global', 'sysui_demo_allowed', '1'); time.sleep(3)
for x in ['enter', 'clock -e hhmm 0941', 'battery -e level 100 -e plugged false', 'network -e wifi show -e level 4 -e fully true', 'network -e mobile hide', 'notifications -e visible false']:
    adb('shell', 'am broadcast -a com.android.systemui.demo -e command ' + x)
sign_in('owner@shop.example.test'); ok('signed in', find('Hello, Alex') is not None)
if bad: picture('0-stopped'); sys.exit(1)
# The shape only changes now: the sign-in needs the taller screen while the keyboard is open.
adb('shell', 'wm', 'size', '1080x1920'); time.sleep(4)
if find('Hello, Alex', 15) is None: adb('shell', 'am', 'start', '-n', PKG + '/.MainActivity')
ok('home', find('Hello, Alex', 60) is not None and find('Book a repair', 30) is not None); tap('Sales today', wait=5); picture('1-home')
ok('repairs', tap('^ ?Repairs *(Repairs)?$', wait=10, last=True) and find('iPhone 15', 30) is not None); picture('2-repairs')
ok('one repair', tap('iPhone 15', wait=10) and find('Cracked screen', 20) is not None); picture('3-repair')
ok('stock', tap('^ ?Stock *(Stock)?$', wait=10, last=True)); time.sleep(2); fill(0, 'iPhone'); ok('stock search', tap('^ ?Search *(Search)?$', wait=10, last=True) and find('Clear case', 20) is not None); picture('4-stock')
ok('buy and sell', tap('Buy and sell *(Buy and sell)?$', wait=10, last=True)); picture('5-buy-sell')
tap('^ ?Home *(Home)?$', wait=10, last=True); find('Hello, Alex', 20); swipe(); ok('book a repair', tap('^ ?Book a repair', wait=20)); find('Customer|Device|Brand', 45); time.sleep(4); picture('6-book'); adb('shell', 'input', 'keyevent', '4')
time.sleep(3); swipe(); ok('reports', tap('^ ?Reports', wait=20)); time.sleep(12); picture('7-reports'); adb('shell', 'input', 'keyevent', '4')
time.sleep(3); ok('Eva', tap('AI view', wait=20) and find('Pick a job', 60) is not None); picture('8-eva')
sys.exit(1 if bad else 0)
