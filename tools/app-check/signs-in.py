#!/usr/bin/env python3
"""Signs in on the emulated phone, against a practice POS with made-up shops, and opens each tab.
usage: signs-in.py <https address of the practice POS> <app id> <the test certificate>   (called by opens.sh)"""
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
    f = os.path.join(os.environ.get('RUNNER_TEMP', '/tmp'), name)
    open(f + '.png', 'wb').write(subprocess.run(['adb', 'exec-out', 'screencap', '-p'], capture_output=True).stdout)
    subprocess.run(['convert', f + '.png', '-resize', '330x', '-quality', '65', f + '.jpg'])
    print('PICTURE', name, base64.b64encode(open(f + '.jpg', 'rb').read()).decode(), flush=True)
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
crash = adb('logcat', '-d', '-b', 'crash'); ok('no crash in the phone log', PKG not in crash); print(crash[-6000:] if PKG in crash else '')
js = [l for l in adb('logcat', '-d', 'ReactNativeJS:E', '*:S').splitlines() if 'ReactNativeJS' in l]; print('app messages:', js[-10:])
sys.exit(1 if bad else 0)
