"""What the phone checks share: look at the emulated phone's screen, tap, type, take a picture. Made-up accounts only."""
import base64, hashlib, hmac, os, re, struct, subprocess, sys, time
import xml.etree.ElementTree as ET
SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'; bad = 0; used = 0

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
def fresh_code():
    global used
    while time.time() % 30 > 18 or int(time.time()) // 30 == used: time.sleep(1) # a code works once
    used = int(time.time()) // 30; return code()
def trust(CA):
    # The phone must trust the practice POS's own certificate: put it with the phone's other ones (emulated phone only).
    h = subprocess.run(['openssl', 'x509', '-inform', 'PEM', '-subject_hash_old', '-noout', '-in', CA], capture_output=True, text=True).stdout.strip()
    adb('root'); time.sleep(3); adb('wait-for-device'); adb('push', CA, f'/data/local/tmp/{h}.0')
    D = '/system/etc/security/cacerts'
    print(adb('shell', f'mkdir -p /data/local/tmp/c && cp {D}/* /data/local/tmp/c/ && mount -t tmpfs tmpfs {D} && mv /data/local/tmp/c/* {D}/ && mv /data/local/tmp/{h}.0 {D}/ && chown root:root {D}/* && chmod 644 {D}/* && chcon u:object_r:system_file:s0 {D}/* && ls {D} | wc -l'))
def finish(pkg):
    crash = adb('logcat', '-d', '-b', 'crash'); ok('no crash in the phone log', pkg not in crash); print(crash[-6000:] if pkg in crash else '')
    js = [l for l in adb('logcat', '-d', 'ReactNativeJS:E', '*:S').splitlines() if 'ReactNativeJS' in l]; print('app messages:', js[-10:])
    sys.exit(1 if bad else 0)
