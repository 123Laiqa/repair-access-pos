#!/usr/bin/env python3
"""The Super Admin app on the emulated phone, against the practice POS: sign in, look at the shops, open one, sign out.
usage: admin.py <https address of the practice POS> <app id> <the test certificate>   (called by opens.sh)"""
import re, sys, time
from phone import *
POS, PKG, CA = sys.argv[1:4]
if not re.match(r'https://10\.0\.2\.2:\d+$', POS): sys.exit('Practice POS on this machine only.')
trust(CA)
def sign_in(email):
    adb('shell', 'pm', 'clear', PKG); adb('shell', 'am', 'start', '-n', PKG + '/.MainActivity')
    ok('sign-in screen', find('Super Admin sign in', 60) is not None); time.sleep(2)
    ok('the POS address is filled in', find('https://pos', 5) is not None)
    fill(0, POS); fill(1, email); fill(2, 'test-password-123456'); tap('^ ?Continue')
sign_in('owner@fix.example.test'); time.sleep(4)
ok('a shop owner cannot sign in here', find('Enter your code', 5) is None)
sign_in('super@example.test'); ok('password accepted', find('Enter your code') is not None)
ok('a recovery code can be typed', tap('Use a recovery code') and find('Recovery code', 10) is not None and tap('Use my authenticator app'))
fill(0, fresh_code()); tap('^ ?Sign in *(Sign in)?$', last=True)
ok('the shops show', find('Sample Parts') is not None and find('Sample Fix', 5) is not None); picture('admin-shops')
ok('a shop opens', tap('Sample Fix') and find('Staff accounts', 20) is not None); ok('read only is said', find('Read only', 5) is not None); picture('admin-shop')
ok('back to the shops', tap('Back') and find('Sample Parts', 20) is not None)
adb('shell', 'input', 'swipe', '500', '1700', '500', '500'); ok('sign out', tap('^ ?Sign out') and find('Super Admin sign in', 20) is not None)
finish(PKG)
