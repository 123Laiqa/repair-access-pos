import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {Grant} from '../eva-private/policy.mjs';

const tab = {id: 1, active: true, windowId: 3, url: 'https://inventory.test/demo', status: 'complete'};
function start() {
  const grant = new Grant();
  grant.allow(tab, 'doc-A', 0, tab.url);
  return grant;
}
test('only the fixed POS endpoint is permitted', () => {
  const manifest = JSON.parse(readFileSync(new URL('../eva-private/manifest.json', import.meta.url)));
  assert.deepEqual(manifest.permissions, ['activeTab', 'scripting']);
  assert.deepEqual(manifest.host_permissions, ['https://pos.phonelabsburnley.co.uk/*']);
  assert.match(manifest.content_security_policy.extension_pages, /connect-src https:\/\/pos\.phonelabsburnley\.co\.uk\/api\/v1\/browser-assist\/eva\/$/);
});
test('no implicit control or other commands', () => {
  for (const kind of ['scroll','type','click','collect_screen','navigate','collect_table','key','back'])
    assert.equal(start().check(tab, kind, 1), undefined);
  const grant = start();
  assert.deepEqual(grant.check(tab, 'read_page', 1).target, {tabId: 1, documentIds: ['doc-A']});
  grant.check(tab, 'control', 2);
  assert.ok(grant.check(tab, 'scroll', 3));
  grant.stop();
  assert.equal(grant.check(tab, 'scroll', 4), undefined);
});
test('navigation, expiry and rebinding permanently revoke', () => {
  for (const change of [{id:2}, {windowId:4}, {url:'https://other.test/'}, {active:false},
    {url:tab.url+'#change'}, {status:'loading'}, {pendingUrl:tab.url}]) {
    const grant = start();
    assert.equal(grant.check({...tab,...change}, 'read_page', 1), undefined);
    assert.equal(grant.check(tab, 'read_page', 2), undefined);
  }
  assert.equal(start().check(tab, 'read_page', 30000), undefined);
  const grant = start();
  grant.allow(tab, 'doc-B', 1);
  assert.equal(grant.check(tab, 'read_page', 2), undefined);
});
