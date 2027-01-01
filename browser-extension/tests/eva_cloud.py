"""Synthetic-only Chromium smoke test. No profile, credentials or real requests."""
from pathlib import Path
from time import monotonic_ns
from playwright.sync_api import sync_playwright

extension = Path(__file__).resolve().parents[1] / 'eva-test'
source = (extension / 'policy.mjs').read_text().split('export class')[0].replace('export function', 'function')
url = 'https://inventory.test/demo'


def route_fixture(route):
    if route.request.url == url and route.request.is_navigation_request():
        return route.fulfill(content_type='text/html', body='<body style="height:2000px"><table><tbody></tbody></table>')
    route.abort()


def simulate(browser, count):
    start = monotonic_ns()
    context = browser.new_context(service_workers='block', accept_downloads=False)
    try:
        context.route('**/*', route_fixture)
        page = context.new_page()
        page.goto(url)
        page.evaluate('n => {document.querySelector("tbody").innerHTML = "<tr></tr>".repeat(n)}', count)
        page.evaluate(source + '\nwindow.fixtureStep = step;')
        def run(kind):
            return page.evaluate('kind => fixtureStep(kind, Date.now()+5000)', kind)
        assert run('read_page') == count
        assert run('scroll') and page.evaluate('scrollY') == 120
        assert run('click') is None
        page.evaluate('document.body.append(document.createElement("input"))')
        assert run('read_page') is None and run('scroll') is None
        assert page.evaluate('fixtureStep("read_page", 0)') is None
    finally:
        context.close()
    print('cloud_ms', (monotonic_ns() - start) // 1_000_000)


with sync_playwright() as p:
    args = ['--disable-background-networking', '--host-resolver-rules=MAP * ~NOTFOUND']
    browser = p.chromium.launch(executable_path='/usr/bin/chromium', args=args)
    for rows in (2, 5):
        simulate(browser, rows)
        assert not browser.contexts

    # Mock Chrome's extension APIs in an ordinary, isolated page. No host permissions.
    context = browser.new_context(service_workers='block', accept_downloads=False)

    def assets(route):
        files = {'popup.html': 'text/html', 'popup.js': 'text/javascript', 'policy.mjs': 'text/javascript'}
        for name, mime in files.items():
            if route.request.url == 'https://extension.test/' + name:
                return route.fulfill(content_type=mime, body=(extension / name).read_text())
        route.abort()

    context.route('**/*', assets)
    page = context.new_page()
    page.set_default_timeout(3000)
    page.add_init_script('''
        const listen = {addListener() {}};
        window.actions = [];
        window.chrome.tabs = {
            onActivated: listen, onRemoved: listen, onReplaced: listen,
            onUpdated: {addListener(fn) { window.changeTab = fn; }},
            query: async () => [{id: 4, windowId: 2, active: true, status: 'complete',
                                url: 'https://inventory.test/demo'}]
        };
        window.chrome.scripting = {executeScript: async ({target, args}) => {
            if (!args) return [{frameId: 0, documentId: 'bound', result: true}];
            if (target.documentIds[0] !== 'bound' || target.tabId !== 4) throw Error();
            window.actions.push(args[0]);
            return [{result: args[0] === 'read_page' ? 7 : true}];
        }};
    ''')
    page.goto('https://extension.test/popup.html')
    assert page.is_disabled('#scroll') and page.is_disabled('#control')
    page.click('#view')
    page.get_by_text('Sharing row count only • 7').wait_for()
    assert page.is_disabled('#scroll')
    page.click('#control')
    page.click('#scroll')
    page.get_by_text('Scrolled once').wait_for()
    page.evaluate("changeTab(4, {status:'loading'})")
    assert page.is_disabled('#scroll')
    elapsed = int(page.get_by_role('status').get_attribute('data-tab-ms'))
    assert 0 < elapsed <= 30000
    print('tab_ms', elapsed)
    assert page.evaluate('actions') == ['read_page', 'scroll']
    context.close()
    browser.close()
    print('Two cloud contexts and mock extension popup passed')
