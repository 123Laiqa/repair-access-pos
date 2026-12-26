import re
src=open('build.py').read(); ns={}; exec(src[src.index('def rep('):src.index('for i,n in names.items()')],ns)
g=open('golive.py').read(); gg={}; exec(g[:g.index('import os\n')],gg)
N={'promise':('t81','Backed'),'finder':('t7','Three Taps'),'workbench':('t8','Workbench'),'stockboard':('t9','Stock Board')}
for s,(k,name) in N.items():
    t=gg['test'](gg['both'](ns['core'](open(f'four/t-{s}.html').read())),s,name)
    d=gg['site'](gg['both'](ns['core'](open(f'four/d-{s}.html').read())))
    if s=='finder':
        fx='  .fd-logo-mark { font-size: 25px; }'
        t,d=[x.replace(fx,'  .fd-logo img.real-logo { max-width: 100%; height: auto; }\n'+fx,1) for x in (t,d)]; assert 'fd-logo img.real' in t and 'fd-logo img.real' in d
    k={'t81':'t81'}.get(k,k); n=k[1:]
    open(f'new/t{n}.html','w').write(t); open(f'new/d{n}.html','w').write(d)
    print(s,[l.strip()[:160] for l in d.split('\n') if re.search(r'PREVIEW(?!-)|Sample data|TEST WEBSITE|data-pick-design|noindex|placeholders in this',l)])
