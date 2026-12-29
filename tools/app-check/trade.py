#!/usr/bin/env python3
"""The SPT trade app on the emulated phone, as a customer who has not signed in. It only reads what sptmanchester.co.uk shows everyone:
no account is made, no form is sent and nothing is ordered.
usage: trade.py <app id>   (called by opens.sh)"""
import sys, time
from phone import *
PKG = sys.argv[1]; BACK = ('shell', 'input', 'keyevent', '4')
adb('shell', 'pm', 'clear', PKG); adb('shell', 'am', 'start', '-n', PKG + '/.MainActivity')
ok('the front page shows brands', find('^ ?Samsung', 60) is not None and find('^ ?Apple', 5) is not None); time.sleep(3); picture('trade-home')
ok('Parts opens', tap('^ ?Parts') and find('^ ?Samsung', 30) is not None); tap('^ ?Displays')
ok('a brand opens its models', tap('^ ?Apple') and find('iPhone', 40) is not None); time.sleep(2); picture('trade-models')
adb(*BACK); fill(0, 'iPhone%s13'); ok('search finds the model', find('^ ?iPhone 13 Pro Max', 40) is not None); picture('trade-search')
ok('the model opens with prices', tap('^ ?iPhone 13 Pro Max') and find('£[0-9]', 40) is not None); time.sleep(3); picture('trade-parts')
item = find('Sign in to order', 10); ok('ordering needs a sign-in', item is not None)
if item is not None: press(item); ok('and opens the sign-in page', find('Forgot your password', 20) is not None); picture('trade-sign-in')
ok('new account form', tap('Create an account') and find('New trade account', 10) is not None)
ok('forgotten password form', tap('Back to sign in') and tap('Forgot your password') and find('Send code', 10) is not None)
ok('basket', tap('^ ?Basket *(Basket)?$', last=True) and find('Your basket is empty', 15) is not None)
ok('orders ask for a sign-in', tap('^ ?Orders *(Orders)?$', last=True) and find('Sign in to see your orders', 15) is not None)
ok('contact form', tap('^ ?More *(More)?$', last=True) and tap('Contact SPT') and find('Your name', 15) is not None); picture('trade-contact')
adb(*BACK); ok('still open at the end', bool(adb('shell', 'pidof', PKG).strip()))
finish(PKG)
