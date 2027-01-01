"""Run against synthetic HTML captured by RaAppBuilderTest. Block all network traffic."""
import sys
from pathlib import Path
from playwright.sync_api import sync_playwright

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path="/usr/bin/chromium")
    for name, width in [('desktop', 1440), ('mobile', 375), ('trade', 1280), ('parts', 320)]:
        page = browser.new_page(viewport={'width': width, 'height': 812})
        page.set_default_timeout(3000)
        page.route('**/*', lambda route: route.abort())
        page.set_content((Path(sys.argv[1]) / (name + '.html')).read_text())
        phone = page.locator('#handset')
        assert phone.is_visible()
        assert phone.evaluate('e => e.scrollWidth <= e.clientWidth')
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        def click(label):
            phone.get_by_role('button', name=label, exact=True).click()
        if name in ('desktop', 'trade'):
            page.locator('input[value="studio@1"]').check()
            assert phone.evaluate("e => e.className === 'studio'")
        for channel in (['Repair', 'Buy', 'Sell', 'Accessories'] if name in ('desktop','mobile') else ['Parts']):
            click(channel)
            phone.locator('.grid button').first.click()
            if channel == 'Repair':
                phone.locator('select').last.select_option(index=1)
                click('Review booking')
                assert 'Wednesday' in phone.inner_text()
            elif channel == 'Sell':
                phone.locator('select').select_option(index=1)
                click('Review offer')
                assert 'Good' in phone.inner_text()
            else:
                phone.locator('select').select_option(index=1)
                click('Add to basket')
                click('Review checkout')
                if channel == 'Parts':
                    assert 'On account' in phone.inner_text()
            click('Simulate confirmation')
            assert 'Nothing was sent' in phone.inner_text()
            click('Start again')
            print(name, width, channel, 'passed')
        if name in ('trade','parts'):
            click('Orders')
            click('Sample order 001 · Accepted')
            assert 'Invoice 001' in phone.inner_text()
            click('Bulk repairs')
            phone.locator('select').last.select_option(index=1)
            click('Review batch')
            click('Simulate confirmation')
            assert 'Repair batch preview' in phone.inner_text()
            print(name, width, 'orders and bulk repair passed')
        page.close()
    browser.close()
