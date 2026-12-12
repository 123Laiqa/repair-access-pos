import re,sys,hashlib
src,js,out=sys.argv[1:4]
h=open(src,encoding='utf-8').read()
pl=open(js,encoding='utf-8').read()
def rep(old,new,count=1):
    global h
    n=h.count(old)
    assert n==count,(n,old[:80])
    h=h.replace(old,new)
rep('<div class="previewbar">','<div class="previewbar" hidden>')
rep("sampleNote='<div class=\"notice tiny\"><strong>Design preview:</strong> sample data and prices. No real booking, order, payment, email or stock change will be made.</div>'","sampleNote=''")
h,n=re.subn(r"const demoProducts=\[.*?\];\n","const demoProducts=[];\n",h,count=1,flags=re.S);assert n==1
h,n=re.subn(r"const demoAccessories=\[.*?\];\n","const demoAccessories=[];\n",h,count=1,flags=re.S);assert n==1
rep("const allProducts=[...demoProducts,...demoAccessories];","const allProducts=[];")
rep('>Close preview</button>','>Close</button>')
rep('<span>Design preview · Published details and payment methods pending POS connection</span>','<span>Prices and stock from our shop system · Pay in store</span>')
rep("<span>Repair · Buy · Sell · Accessories</span>","<span>Repair · Buy · Accessories</span>")
rep("""else if(d.preview){modal(d.preview,d.preview==='Check Status'?'<p>Preview of the tracking entry point. Live lookup is not connected.</p><label>Booking reference<input placeholder="e.g. PL-1234" disabled></label>':'<p>This page is outside the Repair design preview. It will be designed and connected as a separate customer journey.</p>')}""","else if(d.preview){PL.info(d.preview)}")
rep("""${['Apple','Samsung','Google','Sony'].map(b=>`<button data-brand="${b}" data-type="${b==='Sony'?'Gaming Consoles':'Mobile Phones'}">${b}</button>`).join('')}""","${PL.popularBrands()}")
rep('<span class="tiny">Address and opening hours to be supplied by the POS.</span>','${PL.storeLine()}')
rep("<strong>PhoneLabs — Burnley</strong>","<strong>${esc(booking.branch)}</strong>")
rep("if(d.selectservice){e.stopImmediatePropagation();booking.model=","if(d.selectservice){e.stopImmediatePropagation();PL.pickService(d.selectservice);return;booking.model=")
rep("let v=d.val;switch(n){","let v=d.val;if(PL.click(n,v,b))return;switch(n){")
rep("let a=Object.fromEntries(new FormData(f));switch(k){","let a=Object.fromEntries(new FormData(f));if(PL.form(k,a,f))return;switch(k){")
rep("icons();window.addEventListener('hashchange',render);render();", pl+"\nicons();window.addEventListener('hashchange',render);PL.boot();")
rep("</style></head>",".previewbar[hidden],.pl-live [hidden]{display:none!important}.pl-nosell [data-preview=\"Sell\"]{display:none!important}.pl-live button[disabled]{opacity:.5;cursor:not-allowed}</style></head>")
h=h.replace('<title>','<title>',1)


open(out,'w',encoding='utf-8').write(h)
print('ok',len(h),hashlib.sha256(h.encode()).hexdigest()[:12])
