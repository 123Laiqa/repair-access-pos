"""Run from pos/ after exporting the in-memory Laravel test responses."""
from pathlib import Path
from shutil import which
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright

fixtures = Path('storage/framework/testing')
output = Path('../docs/qa/staff-pos-preview')
errors = []


def capture(page, theme, screen, width):
    stem = f'{theme}-{screen}'

    def serve(route):
        path = urlsplit(route.request.url).path
        if route.request.method != 'GET':
            route.abort()
        elif path == '/snapshot':
            route.fulfill(path=fixtures / f'{stem}.html', content_type='text/html')
        elif path == '/pos/checkout/lookup':
            route.fulfill(path=fixtures / f'{theme}-lookup.json', content_type='application/json')
        elif path in ['/pos/layout-font/dm-sans.woff2', '/pos/layout-font/bitter.woff2']:
            route.fulfill(path=Path('resources/pos-fonts') / Path(path).name)
        elif path == '/js/ra-eye.js':
            route.fulfill(path='public/js/ra-eye.js')
        else:
            route.abort()

    page.route('**/*', serve)
    page.goto('http://localhost/snapshot')
    page.evaluate('document.fonts.ready')
    if screen == 'checkout':
        page.select_option('#ra-checkout-branch', label='Branch demo')
        if theme == 'arcade':
            page.wait_for_selector('#ck-tiles .ck-tile')
    assert page.evaluate('document.documentElement.scrollWidth') <= width, stem
    page.screenshot(path=output / f'{stem}-{width}.png')
    if screen == 'checkout':
        page.locator('#ra-cart-search').focus()
        page.keyboard.type('Clear')
        page.keyboard.press('Enter')
        page.wait_for_selector('#ra-cart-search-results button')
        for _ in range(10):
            page.keyboard.press('Tab')
            if page.evaluate("document.activeElement.matches('#ra-cart-search-results button')"):
                break
        else:
            raise AssertionError(f'Result unreachable in {stem}')
        page.keyboard.press('Enter')
        page.wait_for_function("document.querySelector('#ra-cart-total').innerText.includes('12.00')")
    print(stem, width, 'passed')


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=which('chromium'))
    for width, height in [(1440, 950), (390, 844)]:
        for theme in ('arcade', 'folio'):
            for screen in ('home', 'checkout', 'repairs', 'stock'):
                page = browser.new_page(viewport={'width': width, 'height': height}, service_workers='block')
                page.set_default_timeout(5000)
                page.on('pageerror', lambda error: errors.append(error))
                capture(page, theme, screen, width)
                page.close()
    browser.close()
    assert not errors, errors
