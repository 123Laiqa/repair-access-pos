"""Synthetic-only Chromium smoke test. No profile, credentials or real requests."""
from pathlib import Path
from runpy import run_path
from unittest.mock import patch
from time import monotonic_ns
from playwright.sync_api import sync_playwright

extension = Path(__file__).resolve().parents[1] / 'eva-private'
source = (extension / 'policy.mjs').read_text().split('export class')[0].replace('export function', 'function')
url = 'https://inventory.test/demo'


worker = run_path(str(extension.parents[1] / 'pos/tools/eva/count.py'))
for blocked in ['127.0.0.1', '10.0.1.2', '169.254.169.254', '224.0.0.1']:
    with patch('socket.getaddrinfo', return_value=[(None, None, None, None, (blocked,443))]), patch('socket.create_connection') as dial:
        try:
            worker['public_html'](url)
            raise AssertionError('expected IP denial')
        except ValueError:
            dial.assert_not_called()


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
            return page.evaluate('kind => fixtureStep(kind, Date.now()+5000, location.href)', kind)
        assert run('read_page') == count
        assert run('scroll') and page.evaluate('scrollY') == 120
        assert run('click') is None
        assert page.evaluate('fixtureStep("read_page", 0, location.href)') is None
        for field in ['<input type=password>', '<input autocomplete=one-time-code>', '<textarea></textarea>',
                      '<div contenteditable>synthetic login</div>', '<div role=textbox></div>',
                      '<div contenteditable="plaintext-only">synthetic</div>', '<iframe></iframe>']:
            page.evaluate('field => document.body.innerHTML = field', field)
            assert run('read_page') is None and run('scroll') is None
    finally:
        context.close()
    print('cloud_ms', (monotonic_ns() - start) // 1_000_000)


with sync_playwright() as p:
    args = ['--disable-background-networking', '--host-resolver-rules=MAP * ~NOTFOUND']
    browser = p.chromium.launch(executable_path='/usr/bin/chromium', args=args)
    assert worker['render'](browser, url, '<table><tr><td>x</td></tr></table>') == 1
    for content in ['<input type=password>', '<div contenteditable>test</div>', '<form></form>']:
        try:
            worker['render'](browser, url, content)
            raise AssertionError('expected private page denial')
        except ValueError:
            assert not browser.contexts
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
        window.calls = [];
        window.fetch = async (url, options) => {
            if (!url.startsWith('https://pos.phonelabsburnley.co.uk/api/v1/browser-assist/eva/')
                || options.credentials !== 'omit' || options.redirect !== 'error') throw Error();
            const op = url.split('/').pop();
            const kind = window.kind;
            window.calls.push([op, JSON.parse(options.body)]);
            return {ok: true, json: async () => op === 'pair' ?
                {kind,token:'fake',shop:'A',target:'https://inventory.test/demo'} : {kind,remaining_ms:20000}};
        };
        window.chrome.tabs = {
            onActivated: listen, onRemoved: listen, onReplaced: listen,
            onUpdated: {addListener(fn) { window.changeTab = fn; }},
            query: async () => [{id: 4, windowId: 2, active: true, status: 'complete',
                                url: 'https://inventory.test/demo'}]
        };
        window.chrome.scripting = {executeScript: async ({target, args}) => {
            if (args.length === 1) return [{frameId: 0, documentId: 'bound', result: true}];
            if (target.documentIds[0] !== 'bound' || target.tabId !== 4) throw Error();
            window.actions.push(args[0]);
            return [{result: args[0] === 'read_page' ? 7 : true}];
        }};
    ''')
    for kind in ['scroll','read_page','revoke']:
        page.goto('https://extension.test/popup.html')
        page.evaluate('kind => window.kind = kind', 'scroll' if kind == 'revoke' else kind)
        assert page.is_disabled('#scroll') and page.is_disabled('#control') and page.is_disabled('#view')
        page.fill('#code', 'ABCDEFGH')
        page.click('#pair')
        page.click('#view')
        if kind != 'read_page':
            assert page.is_disabled('#scroll')
            page.click('#control')
            if kind == 'revoke':
                page.evaluate("changeTab(4, {status:'loading'})")
                assert page.is_disabled('#scroll')
                assert page.evaluate('actions') == []
                assert page.evaluate('calls.map(c=>c[0])') == ['pair','stop']
                continue
            page.click('#scroll')
        page.get_by_text('Completed once. Access ended.').wait_for()
        assert page.evaluate('actions') == [kind]
        assert page.evaluate('calls.map(c=>c[0])') == ['pair','run','finish']
        assert page.evaluate('calls[2][1]') == ({'rows':7} if kind == 'read_page' else {})
    context.close()
    browser.close()
    print('Two cloud contexts, private fields, mock tab count, scroll and revoke passed')
