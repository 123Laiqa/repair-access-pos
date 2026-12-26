// Sends one signed .aab to Google Play's INTERNAL TESTING track as a DRAFT release.
// It can't publish: the track and the status are fixed here, and a person has to press "Roll out" in Play Console.
// No packages needed (Node 18+). The key comes from the PLAY_SERVICE_ACCOUNT_JSON environment variable and is never printed.
//
//   node tools/store-upload/play-upload.mjs <package name> <file.aab> <release name>
import { createSign } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';

export const TRACK = 'internal';
export const STATUS = 'draft';
const SCOPE = 'https://www.googleapis.com/auth/androidpublisher';
const TOKEN_URL = 'https://oauth2.googleapis.com/token';
const API = 'https://androidpublisher.googleapis.com';

const b64 = (v) => Buffer.from(typeof v === 'string' ? v : JSON.stringify(v)).toString('base64url');

export function signedAssertion(account, now = Math.floor(Date.now() / 1000)) {
  const body = `${b64({ alg: 'RS256', typ: 'JWT' })}.${b64({ iss: account.client_email, scope: SCOPE, aud: TOKEN_URL, iat: now, exp: now + 1800 })}`;
  return `${body}.${createSign('RSA-SHA256').update(body).sign(account.private_key, 'base64url')}`;
}

export function readAccount(text) {
  let account;
  // The parser's own message can quote the text, so it is not passed on.
  try { account = JSON.parse(text); } catch { throw new Error('PLAY_SERVICE_ACCOUNT_JSON is not valid JSON. Paste the whole key file, from { to }.'); }
  if (account?.type !== 'service_account' || !account.client_email || !account.private_key) {
    throw new Error('PLAY_SERVICE_ACCOUNT_JSON is not a service account key file.');
  }
  return account;
}

async function call(fetcher, what, url, options) {
  const res = await fetcher(url, options);
  if (res.ok) return res.json();
  const reason = (await res.json().catch(() => null))?.error;
  const hint = res.status === 404 ? ' The app must exist in Play Console, and its first file must be uploaded there by hand.'
    : res.status === 401 || res.status === 403 ? ' Invite the service account in Play Console > Users and permissions, for this app.' : '';
  throw new Error(`${what} failed (${res.status}): ${reason?.message ?? reason ?? 'no reason given'}.${hint}`);
}

export async function upload({ account, packageName, file, name, fetcher = fetch }) {
  const { access_token: token } = await call(fetcher, 'Google sign-in', TOKEN_URL, {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ grant_type: 'urn:ietf:params:oauth:grant-type:jwt-bearer', assertion: signedAssertion(account) }).toString(),
  });
  const auth = { authorization: `Bearer ${token}` };
  const json = { ...auth, 'content-type': 'application/json' };
  const app = `/androidpublisher/v3/applications/${encodeURIComponent(packageName)}/edits`;

  // Nothing changes in Play Console until the last call (commit), so a failure part-way leaves it as it was.
  const { id } = await call(fetcher, 'Opening the app', `${API}${app}`, { method: 'POST', headers: json, body: '{}' });
  const { versionCode } = await call(fetcher, 'Uploading the file', `${API}/upload${app}/${id}/bundles?uploadType=media`, {
    method: 'POST', headers: { ...auth, 'content-type': 'application/octet-stream' }, body: file,
  });
  await call(fetcher, 'Making the draft release', `${API}${app}/${id}/tracks/${TRACK}`, {
    method: 'PUT', headers: json,
    body: JSON.stringify({ track: TRACK, releases: [{ name, status: STATUS, versionCodes: [String(versionCode)] }] }),
  });
  await call(fetcher, 'Saving', `${API}${app}/${id}:commit`, { method: 'POST', headers: auth });
  return versionCode;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const [packageName, path, name] = process.argv.slice(2);
  try {
    if (!packageName || !path || !name) throw new Error('Usage: play-upload.mjs <package name> <file.aab> <release name>');
    const code = await upload({ account: readAccount(process.env.PLAY_SERVICE_ACCOUNT_JSON ?? ''), packageName, file: await readFile(path), name });
    console.log(`::notice title=Google Play::${packageName} build ${code} is a draft in Internal testing. Nobody gets it until you roll it out in Play Console.`);
  } catch (e) {
    console.log(`::error title=Google Play upload::${e.message}`);
    process.exit(1);
  }
}
