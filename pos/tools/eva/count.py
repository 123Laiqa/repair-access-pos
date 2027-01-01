"""Only the trusted POS supplies a preapproved, exact, public HTTPS URL on stdin."""
import http.client
import ipaddress
import re
import socket
import ssl
import sys
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright


def public_html(url):
    if not re.fullmatch(r'https://[a-z0-9.-]+\.[a-z]{2,}/[a-zA-Z0-9/_-]*', url):
        raise ValueError()
    target = urlsplit(url)
    # Pin one public IPv4 address through connect, preserving TLS server-name checks.
    ip = socket.getaddrinfo(target.hostname, 443, socket.AF_INET, socket.SOCK_STREAM)[0][4][0]
    address = ipaddress.ip_address(ip)
    if not address.is_global or address.is_multicast:
        raise ValueError()
    conn = http.client.HTTPSConnection(target.hostname, timeout=3)
    try:
        with socket.create_connection((ip, 443), timeout=3) as raw:
            conn.sock = ssl.create_default_context().wrap_socket(raw, server_hostname=target.hostname)
            conn.request('GET', target.path, headers={'Accept': 'text/html'})
            reply = conn.getresponse()
            if reply.status != 200 or reply.headers.get_content_type() != 'text/html':
                raise ValueError()
            body = reply.read(1_000_001)
            if len(body) > 1_000_000:
                raise ValueError()
            return body.decode('utf-8')
    finally:
        conn.close()


def count(url, html):
    with sync_playwright() as api:
        browser = api.chromium.launch(chromium_sandbox=True, args=['--disable-background-networking',
            '--host-resolver-rules=MAP * ~NOTFOUND'])
        try:
            return render(browser, url, html)
        finally:
            browser.close()


def render(browser, url, html):
    context = browser.new_context(java_script_enabled=False, service_workers='block', accept_downloads=False)
    try:
        page = context.new_page()
        served = False

        def route(request):
            nonlocal served
            if not served and request.request.url == url and request.request.is_navigation_request() and request.request.frame == page.main_frame:
                served = True
                request.fulfill(body=html, content_type='text/html; charset=utf-8',
                    headers={'Content-Security-Policy': "default-src 'none'; form-action 'none'; base-uri 'none'"})
            else:
                request.abort()
        context.route('**/*', route)
        page.goto(url, timeout=4000)
        if not served or page.url != url or page.locator('input,select,textarea,iframe,object,embed,[contenteditable],meta[http-equiv],form,[role=textbox],[autocomplete],[data-private]').count():
            raise ValueError()
        return page.locator('tbody tr').count()
    finally:
        context.close()


if __name__ == '__main__':
    try:
        target = sys.stdin.read(256)
        print(count(target, public_html(target)))
    except Exception:
        sys.exit(1)
