"""Validate the standalone and authenticated renderings. Arguments: captured views, axe-core JS, output folder."""
from pathlib import Path
import sys
from playwright.sync_api import sync_playwright

views, axe, out = map(Path,sys.argv[1:])
names=['01-Match-my-website','02-Pocket-Care','03-Supply-Desk','04-Workshop','05-Ledger']
errors=[]
with sync_playwright() as w:
    browser=w.chromium.launch(executable_path='/usr/bin/chromium')
    def load(name,width):
        p=browser.new_page(viewport={'width':width,'height':930},device_scale_factor=3 if width==420 else 1)
        p.route('**/*',lambda r:r.abort())
        p.on('pageerror',lambda e:errors.append(str(e)))
        p.set_default_timeout(2500)
        p.set_content((views/(name+'.html')).read_text())
        return p
    def audit(p,scope,caption):
        if not p.evaluate('Boolean(window.axe)'):
            p.evaluate(axe.read_text())
        findings=p.evaluate("""async scope=>(await axe.run(document.querySelector(scope),{
          runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}
        })).violations.map(v=>[v.id,v.nodes.map(n=>n.target)])""",scope)
        if findings: errors.append((caption,findings))
    for width in [420,320,1280]:
        page=load('concepts',width)
        phone=page.locator('#device')
        for i,name in enumerate(names):
            page.locator('[name=theme]').nth(i).check()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            assert phone.evaluate("e=>e.scrollWidth<=e.clientWidth && e.querySelector('.body').scrollWidth<=e.clientWidth")
            if width==420:
                audit(page,'html',name)
                assert page.locator('.body').evaluate('e=>e.scrollHeight<=e.clientHeight'),name
                phone.screenshot(path=out/(name+'.png'))
            if i==2:
                phone.locator('.stockrow button').last.click()
                assert 'adhesive' in phone.inner_text()
                phone.locator('[data-key=home]').click()
            phone.locator('.feature button').click()
            if i==1:
                phone.get_by_text('Start touch check').click()
                for square in phone.locator('.pad button').all(): square.click()
                phone.get_by_text('Red',exact=True).click()
                phone.get_by_text('Looks clear').click()
                assert '9 targets' in phone.inner_text()
            elif i==3:
                phone.get_by_text('Review batch').click()
                phone.get_by_text('Simulate confirmation').click()
            elif i==4:
                phone.get_by_text('Sample order 001 · Accepted').click()
                assert 'Invoice 001' in phone.inner_text()
            else:
                phone.locator('.grid button').first.click()
                if i==2:
                    phone.get_by_text('Add to basket').click()
                    phone.get_by_text('Review checkout').click()
                else:
                    phone.get_by_text('Review booking').click()
                phone.get_by_text('Simulate confirmation').click()
            if width==420: audit(page,'#device',name+' flow')
            phone.locator('[data-key=home]').click()
        page.locator('[name=theme]').first.check()
        page.get_by_role('button',name='Move Buy up on home').press('Enter')
        assert phone.locator('.actions b').first.inner_text()=='Buy'
        page.get_by_role('button',name='Move Buy up in navigation').press('Space')
        assert phone.locator('.dock button').nth(1).inner_text()=='Buy'
        page.locator('#tiles [value=test]').uncheck()
        assert 'Test My Phone' not in phone.inner_text()
        page.locator('#shortcuts [value=buy]').uncheck()
        assert phone.locator('[data-key=buy]').count()==0
        page.locator('#review').click()
        assert 'Nothing has been submitted' in page.locator('#review-note').inner_text()
        page.close()
        print(width,'five journeys, keyboard ordering, visibility and review passed')
    for view in ['saved','studio']:
        page=load(view,390)
        assert page.locator('.dock button').all_inner_texts()==['Home','Repair','Test']
        page.locator('.dock button').last.click()
        assert page.locator('#device .check').is_visible()
        if view=='saved':
            assert '?kind=retail&confirm=1#review' in page.locator('a').get_attribute('href')
        else:
            page.locator('#tiles [value=test]').uncheck()
            assert 'Test My Phone' not in page.locator('#device').inner_text()
        page.close()
    browser.close()
assert not errors, errors
print('Saved preview and POS editor passed. No automated WCAG violations found.')
