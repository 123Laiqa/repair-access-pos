#!/usr/bin/env python3
"""Read-only source and Laravel route preflight, no DB writes or external calls."""
import json,subprocess,sys,pathlib,hashlib,datetime
root=pathlib.Path(sys.argv[1] if len(sys.argv)>1 else '.').resolve()
checks=[]
def check(name,ok,detail=''):
 checks.append({'check':name,'pass':bool(ok),'detail':detail})
def cmd(args,timeout=35):
 return subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.PIPE,universal_newlines=True,timeout=timeout)
files=['artisan','composer.json','routes/web.php','app/Http/Middleware/ResolveRegisteredStorefrontDomain.php','routes/storefront-account.php']
for file in files: check('file '+file,(root/file).is_file())
if (root/'artisan').is_file():
 p=cmd(['php','artisan','route:list','--json'],60)
 check('Laravel route:list executes',p.returncode==0,p.stderr[:500] if p.returncode else '')
 if p.returncode==0:
  routes=json.loads(p.stdout); paths=[r.get('uri','') for r in routes]
  keys={
   'Checkout':['pos/checkout'],
   'Returns and refunds':['pos/returns','pos/refunds'],
   'Stock transfer':['pos/stock-controls/transfer'],
   'Supplier purchase orders':['pos/purchase-orders'],
   'Repair tickets':['pos/repairs'],
   'Catalogue manager':['pos/catalog-manager'],
   'Customer support':['pos/customer-support'],
   'Storefront customer account':['storefront/account/session','storefront/account/support'],
  }
  for name, patterns in keys.items():
   matched={x:sum(x in p for p in paths) for x in patterns}
   check('route group '+name,all(matched.values()),str(matched))
  account=[r for r in routes if r.get('uri','').startswith('storefront/account')]
  check('account routes count',len(account)>=11,f'{len(account)} routes')
  mw='App\\Http\\Middleware\\ResolveRegisteredStorefrontDomain'
  check('registered host middleware on account routes',len(account)>0 and all(any('ResolveRegisteredStorefrontDomain' in str(m) for m in r.get('middleware',[])) for r in account),f'{len(account)} inspected')
  check('total POS routes',sum(p.startswith('pos/') for p in paths)>400, f'{sum(p.startswith("pos/") for p in paths)}')
  check('unique method+uri',len({(r.get('method'),r.get('uri')) for r in routes})==len(routes),'compare exact method and path')
else: routes=[]
phpfiles=list((root/'app').rglob('*.php'))+list((root/'routes').rglob('*.php'))
fail=[]
for f in phpfiles:
 p=cmd(['php','-l',str(f)],10)
 if p.returncode: fail.append(str(f.relative_to(root)))
check('PHP syntax in app/ and routes/',not fail,f'{len(phpfiles)} files; failures: {fail[:12]}')
exts=cmd(['php','-m'])
installed=set(exts.stdout.lower().split())
missing=[k for k in ['dom','mbstring','xmlwriter','pdo_sqlite'] if k not in installed]
check('PHP extensions for PHPUnit',not missing,'missing: '+','.join(missing) if missing else 'available')
for f in files[3:]:
 if (root/f).is_file():check('SHA256 '+f,True,hashlib.sha256((root/f).read_bytes()).hexdigest())
report={'generated_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'root':str(root),'overall':'PREFLIGHT ONLY - NOT LIVE ACCEPTANCE','checks':checks,'pass_count':sum(x['pass'] for x in checks),'fail_count':sum(not x['pass'] for x in checks)}
print(json.dumps(report,indent=2));sys.exit(0 if report['fail_count']==0 else 2)
