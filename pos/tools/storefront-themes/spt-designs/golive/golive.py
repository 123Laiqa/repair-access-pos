import re
N={2:('mobilefun','Gadget Hub'),3:('sentrix','Wholesale Pro'),4:('surgery','Repair Lab'),5:('iparts','Parts Express'),6:('replacebase','Fix Supply'),'first':('partscounter','Parts Counter')}
def one(s,a,b):
    assert s.count(a)==1,(a[:70],s.count(a)); return s.replace(a,b)
def cut(s,a,b,new):
    i=s.index(a); j=s.index(b,i); return s[:i]+new+s[j:]
HELP='''function contactPage() {
    view().innerHTML = `<div class="wrap narrow"><h1>Contact SPT</h1>
      <div class="panel"><h3>Email</h3><p><a href="mailto:support@sptmanchester.co.uk">support@sptmanchester.co.uk</a></p>
      <p>About an order? Open Support Center in the SPT app to chat with the team.</p>
      <p><a class="btn ghost" href="https://sptmanchester.co.uk/help-support/">Help and opening hours</a></p></div></div>`;
  }
'''
DEL='''function deliveryPage() {
    view().innerHTML = `<div class="wrap narrow prose"><h1>Delivery and returns</h1>
      <h2>Delivery</h2><p>You choose the delivery option at checkout, where each one shows its price before you pay.</p>
      <h2>Returns</h2><p>The return policy is in the SPT app under More. For help with a return, email <a href="mailto:support@sptmanchester.co.uk">support@sptmanchester.co.uk</a> with your order number.</p>
    </div>`;
  }
  '''
POP='''  // Test websites only. The pop-up says what will happen; the owner then signs in to the POS and confirms there.
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-pick-design]');
    if (!b) return;
    const d = document.createElement('dialog'); d.className = 'dp-pop'; d.setAttribute('aria-labelledby', 'dp-h');
    d.innerHTML = `<h2 id="dp-h">Replace the website on sptmanchester.co.uk?</h2>
      <p><b>sptmanchester.co.uk is a live website.</b> The existing website there will be replaced with this design, <b>${esc(b.dataset.name)}</b>, and customers will see it straight away.</p>
      <p>Next, sign in to your POS as the owner and confirm. The existing website is copied first, so you can put it back.</p>
      <div class="dp-row"><button type="button" class="dp-yes">Yes, continue</button><button type="button" class="dp-no">No, keep the existing website</button></div>`;
    document.body.append(d); d.addEventListener('close', () => d.remove());
    d.querySelector('.dp-no').onclick = () => d.close();
    d.querySelector('.dp-yes').onclick = () => { location.href = b.dataset.href; };
    d.showModal(); d.querySelector('.dp-no').focus();
  });
'''
CSS='''.design-pick { position: relative; z-index: 60; }
.design-pick .dp-btn { min-height: 44px; padding: 10px 18px; font-size: 14px; line-height: 1.2; }
.dp-pop { max-width: 460px; width: calc(100% - 32px); border: 0; border-radius: 16px; padding: 24px; background: #fff; color: #111827; font: 400 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; box-shadow: 0 24px 60px rgba(0, 0, 0, .35); }
.dp-pop::backdrop { background: rgba(17, 24, 39, .6); }
.dp-pop h2 { margin: 0 0 10px; font: 700 21px/1.25 system-ui, sans-serif; color: #111827; } .dp-pop p { margin: 0 0 12px; }
.dp-row { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 18px; }
.dp-row button { min-height: 48px; padding: 10px 18px; border-radius: 12px; font: 700 15px/1.2 system-ui, sans-serif; cursor: pointer; border: 1px solid #D1D5DB; background: #fff; color: #111827; }
.dp-row .dp-yes { background: #15803D; border-color: #15803D; color: #fff; }
'''
def both(s):
    s=s.replace("eta: 'Ready in 1 hour'","eta: 'We tell you when it is ready'")
    s=cut(s,'function contactPage() {','  function deliveryPage','%s\n'%HELP) if 'function deliveryPage' in s else s
    s=cut(s,'function deliveryPage() {','const notFoundHtml',DEL)
    s=re.sub(r'<span class="(?:muted small|ip-note)">Sample data</span>','',s)
    s=s.replace('Fast movers this week','Popular parts').replace('Trending parts this week','Popular parts')
    s=re.sub(r'\s*<p class="mf-note">Sample data[^<]*</p>','',s)
    a=s.index('  // Test websites only: the live hookup replaces this'); b=s.index("  window.addEventListener('hashchange', route);",a)
    return s[:a]+s[b:]
def test(s,slug,name):
    bar=f'''<div id="design-pick" class="design-pick" data-theme-slug="{slug}"><div class="wrap"><span>Test website: the <b>{name}</b> design</span><button type="button" class="dp-btn" data-pick-design="{slug}" data-name="{name}" data-href="https://pos.sptmanchester.co.uk/pos/app-management/spt/website?use={slug}">Go live with this website on sptmanchester.co.uk</button></div></div>'''
    s=re.sub(r'\s*<div id="design-pick" class.*?</div></div>\n','\n',s,1)
    s=one(s,'<header id="site-header"></header>',bar+'\n  <header id="site-header"></header>')
    s=one(s,".design-pick .dp-btn:hover { background: #4ADE80; }",".design-pick .dp-btn:hover { background: #4ADE80; }\n"+CSS)
    return one(s,"  window.addEventListener('hashchange', route);",POP+"  window.addEventListener('hashchange', route);")
def site(s):
    s=re.sub(r'<title>.*?</title>','<title>SPT Smart Part Traders · Trade phone parts, Manchester</title>',s,1)
    s=re.sub(r'<meta name="robots"[^>]*>','<meta name="description" content="Exact-fit phone and tablet repair parts for UK repair shops, from SPT Smart Part Traders in Manchester.">',s,1)
    s=s.replace('Test website · live SPT catalogue · not the live site','© SPT Smart Part Traders · Manchester')
    s=re.sub(r'\s*<span class="[^"]*flag[^"]*">(?:PREVIEW|TEST WEBSITE)(?:<span[^>]*>[^<]*</span>)?[^<]*</span>','',s)
    s=re.sub(r'\s*<span class="wb-flag"><b>PREVIEW</b>.*?</span></span>','',s)
    # The privacy policy and help pages that are on the website today stay, and every design links to them.
    a="renderFooter(); renderPreviewPanel(); route();"; assert s.count(a)==1
    return s.replace(a,"renderFooter(); $('#site-footer').insertAdjacentHTML('beforeend', '<div class=\"wrap small\" style=\"padding-bottom:18px\"><a href=\"/privacy-policy/\" style=\"color:inherit\">Privacy policy</a> &nbsp; <a href=\"/help-support/\" style=\"color:inherit\">Help and support</a></div>'); renderPreviewPanel(); route();")
import os
for k,(slug,name) in N.items():
    t=both(open(f'new-before-golive/{"t%s"%k if k!="first" else k}.html').read())
    d=both(open(f'new-before-golive/{"d%s"%k if k!="first" else k}.html').read())
    open('new/first.html' if k=='first' else f'new/t{k}.html','w').write(test(t,slug,name))
    d=site(d)
    left=[l.strip()[:200] for l in d.split('\n') if re.search(r'PREVIEW(?!-)|Sample data|TEST WEBSITE|data-pick-design|noindex|placeholders in this',l)]
    print(slug,left)
    open('new/d1.html' if k=='first' else f'new/d{k}.html','w').write(d)
