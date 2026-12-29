"""Actual concurrent HTTP/post requests against a disposable test server, plus owner-row races."""
from urllib.request import build_opener, HTTPCookieProcessor, Request, HTTPRedirectHandler
from urllib.error import HTTPError
from urllib.parse import urlencode, urlsplit
from http.cookiejar import CookieJar
from copy import deepcopy
from concurrent.futures import ThreadPoolExecutor
import json, os, re, subprocess, sys
BASE=os.environ['APP_URL']
FIXTURE=json.load(open(sys.argv[1]))
PHP=os.environ.get('PHP_BIN','php')
TMP=FIXTURE['temporary']
ORIGINAL=FIXTURE['original']
REPLACEMENT='Synthetic-Private-New-7291'
assert BASE.startswith('http://127.0.0.1:') and os.environ.get('RA_HANDOVER_QA_ONLY')=='1'
class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
class Client:
    def __init__(self,jar=None):
        self.jar=jar or CookieJar()
        self.opener=build_opener(HTTPCookieProcessor(self.jar),NoRedirect())
    def clone(self):
        j=CookieJar()
        for c in self.jar: j.set_cookie(deepcopy(c))
        return Client(j)
    def call(self,path,data=None,token=None):
        if data is not None:
            data=dict(data)
            if token: data['_token']=token
            data=urlencode(data).encode()
        req=Request(BASE+path,data=data,headers={'Accept':'text/html'})
        try: resp=self.opener.open(req,timeout=30)
        except HTTPError as e: resp=e
        target=urlsplit(resp.headers.get('Location','')).path or ('/' if resp.status==302 else '')
        return (resp.status,target,resp.read().decode(errors='replace'))
    def token(self,path):
        code,_,body=self.call(path)
        assert code==200,(path,code)
        m=re.search(r'name="_token" value="([^"]+)"',body)
        assert m,path
        return m.group(1)
    def login(self,pwd,email='prepared@example.test'):
        return self.call('/login',{'email':email,'password':pwd},self.token('/login'))[:2]
def fixture(*args):
    return json.loads(subprocess.check_output([PHP,'tools/ci/customer-handover-fixture.php',*args],text=True))
def row(alias='prepared'):
    r=fixture('state',alias); return (r['state'],r['skips'])
def parallel(a,b):
    with ThreadPoolExecutor(2) as ex:
        f=[ex.submit(x) for x in (a,b)]; return [j.result() for j in f]
def new_login_pair(pwd):
    clients=[Client(),Client()]
    result=parallel(lambda:clients[0].login(pwd),lambda:clients[1].login(pwd))
    expected='/account/customer-handover/password' if pwd==TMP else '/account/two-step/setup'
    if any(x!=(302,expected) for x in result):
        diagnostics=[]
        for c,response in zip(clients,result):
            diagnostics.append((response,[(k.name,k.domain,k.secure,k.path) for k in c.jar]))
        raise AssertionError(('Unexpected login redirect (no cookie values logged)',diagnostics,fixture('state')))
    return clients
a,b=new_login_pair(TMP)
res=parallel(lambda:a.call('/account/customer-handover/password')[:2],lambda:b.call('/account/customer-handover/password')[:2])
assert sorted(x[0] for x in res)==[200,403],res
winner=[a,b][[x[0] for x in res].index(200)]
token=winner.token('/account/customer-handover/password')
assert winner.call('/account/customer-handover/password',{'password':REPLACEMENT,'password_confirmation':REPLACEMENT},token)[:2]==(302,'/account/two-step/setup')
assert row()==('claimed',0)
print('Two simultaneous temporary-password sign-ins: only one active, stale refused; password forced.')
for target in range(1,4):
    if target==1: current=winner
    else:
        a,b=new_login_pair(REPLACEMENT)
        res=parallel(lambda:a.call('/account/two-step/setup')[:2],lambda:b.call('/account/two-step/setup')[:2])
        assert sorted(x[0] for x in res)==[200,403],res
        current=[a,b][[x[0] for x in res].index(200)]
    token=current.token('/account/two-step/setup')
    duplicated=current.clone()
    res=parallel(lambda:current.call('/account/customer-handover/later',{},token)[:2],lambda:duplicated.call('/account/customer-handover/later',{},token)[:2])
    assert res==[(302,'/'),(302,'/')],res
    assert row()==('claimed',target),row()
    assert current.call('/pos')[0]==200
    print(f'Concurrent duplicate skip {target}: one server-side increment.')
a,b=new_login_pair(REPLACEMENT)
res=parallel(lambda:a.call('/account/two-step/setup')[:2],lambda:b.call('/account/two-step/setup')[:2])
assert sorted(x[0] for x in res)==[200,403],res
current=[a,b][[x[0] for x in res].index(200)]
token=current.token('/account/two-step/setup')
dupe=current.clone()
res=parallel(lambda:current.call('/account/customer-handover/later',{},token)[:2],lambda:dupe.call('/account/customer-handover/later',{},token)[:2])
assert res==[(302,'/account/two-step/setup'),(302,'/account/two-step/setup')],res
assert row()==('claimed',3),row()
assert current.call('/pos')[:2]==(302,'/account/two-step/setup')
print('Concurrent fourth skips refused, count stays 3.')
other=Client()
assert other.login(ORIGINAL,'unrelated@example.test')[0]==302
assert other.call('/pos')[0]==200
assert fixture('state','unrelated')['state'] is None
print('Unrelated tenant login unchanged.')
# Actual reset HTTP request races an independent arm service process; whichever obtains the owner lock first,
# arming either prevents token creation or deletes the token before the other transaction can continue.
reset=Client(); reset_csrf=reset.token('/forgot-password')
res=parallel(lambda:fixture('arm','reset-race'),lambda:reset.call('/forgot-password',{'email':'reset-race@example.test'},reset_csrf)[:2])
assert res[0]['status']==200 and res[1][0]==302,res
state=fixture('state','reset-race')
assert state['state']=='armed' and state['tokens']==0,state
print('Concurrent password-reset request vs arming: no reset token survived.')
# The owner lock serializes a real PIN write and arm. Never permit both a PIN and an armed handover.
res=parallel(lambda:fixture('arm','pin-race'),lambda:fixture('pin','pin-race'))
assert sorted(r['status'] for r in res) in ([200,403],[200,422]),res
state=fixture('state','pin-race')
assert (state['state']=='armed' and state['pins']==0) or (state['state'] is None and state['pins']==1),state
print('Concurrent offline PIN setup vs arming: exactly one side permitted.')
