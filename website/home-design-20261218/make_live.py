import re,sys
src,out=sys.argv[1],sys.argv[2]
s=open(src).read()
POS='https://pos.phonelabsburnley.co.uk'
def rep(a,b,count=None,first=False):
    global s
    n=s.count(a)
    assert n>0,a
    if count is not None: assert n==count,(a,n)
    s=s.replace(a,b,1) if first else s.replace(a,b)
rep('<title>Repair Access home page</title>','<title>Repair Access · POS for repair shops and phone stores</title>')
s,n=re.subn(r'<meta name="claude:search" content="[^"]*">','''<meta name="description" content="Repairs, phone sales, trade-ins and stock in one POS for UK mobile repair shops and phone stores.">
<meta name="robots" content="index,follow">
<link rel="canonical" href="https://phonelabsburnley.co.uk/">
<meta property="og:type" content="website"><meta property="og:site_name" content="Repair Access">
<meta property="og:title" content="Repair Access · POS for repair shops and phone stores">''',s); assert n==1
rep('<a class="login" href="#top">Log in</a>',f'<a class="login" href="{POS}/login">Log in</a>',1)
rep('`<a href="#top">Log in</a>',f'`<a href="{POS}/login">Log in</a>',1)
rep('href="#start"',f'href="{POS}/start-trial"')
rep('<a class="btn w" href="#top">Start free trial</a>',f'<a class="btn w" href="{POS}/start-trial">Start free trial</a>',1)
rep('<a href="#top">Repair shops</a><a href="#top">Trade sellers</a><a href="#top">Retail and trade</a>','<a href="/repair-shops.html">Repair shops</a><a href="/trade-suppliers.html">Trade sellers</a><a href="#modes">Retail and trade</a>',1)
rep('<a href="#top">About</a><a href="#top">Contact</a><a href="#top">Book a demo</a>','<a href="/about.html">About</a><a href="/contact.html">Contact</a><a href="/demo.html">Book a demo</a>',1)
rep('<a href="#top" style="padding:0">Terms</a><a href="#top" style="padding:0">Privacy</a><a href="#top" style="padding:0">Cookies</a>',f'<a href="{POS}/terms" style="padding:0">Terms</a><a href="{POS}/privacy" style="padding:0">Privacy</a>',1)
rep('const lgChip=(n,c)=>`<span class="lg"><u style="background:${c}">${esc(ini(n))}</u>${esc(n)}</span>`;',
 "const LIVE=new Set(['SumUp','Worldpay','Stripe','Central IMEI history']);const soon=n=>LIVE.has(n)?'':'<small class=\"soon\">Soon</small>';\nconst lgChip=(n,c)=>`<span class=\"lg\"><u style=\"background:${c}\">${esc(ini(n))}</u>${esc(n)}${soon(n)}</span>`;",1)
rep('<span class="cnt2">${cntTxt(i[2])}</span></div>','<span class="cnt2">${LIVE.has(i[0])?\'Available now\':\'Coming soon\'}</span><small style="color:var(--mut);font-size:12px">${cntTxt(i[2])}</small></div>',1)
rep('<em>Connect</em>','<em>${LIVE.has(i[0])?\'Connect\':\'Coming soon\'}</em>',1)
rep("Picked from what the top 20 repair shop POS systems offer, plus a few only we have.'","Picked from what the top 20 repair shop POS systems offer, plus a few only we have. Available now: SumUp, Worldpay and Stripe payments and Central IMEI history. The rest are on our roadmap and marked Coming soon.'",1)
rep("c.s+'. Connect them from Settings in your POS.'","c.s+'. Ones marked Coming soon are on our roadmap and not available yet.'",1)
rep('<p class="sample">A simulated screen recording with sample customers, suppliers and prices</p>','<p class="sample">A simulated screen recording with sample customers, suppliers and prices. Ordering from trade sellers, the delivery map and delivery options are coming soon.</p>',1)
rep('<div class="stores">','<p class="sample d" style="text-align:left">Apps are in testing and coming soon to the app stores.</p><div class="stores" aria-label="Coming soon">',1)
rep('</style>','.lg .soon{font-size:10px;font-weight:700;color:#8A5A00;background:#FFF1D6;border-radius:999px;padding:1px 6px;margin-left:2px}\n</style>',first=True)
open(out,'w').write(s)
print('ok',len(s))
