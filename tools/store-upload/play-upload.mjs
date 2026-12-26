// Sends one signed .aab to Google Play's INTERNAL TESTING track as a DRAFT release.
// It can't publish: the track and the status are fixed here, and a person has to press "Roll out" in Play Console.
// No packages needed (Node 18+). PLAY_ACCESS_TOKEN is a short-lived Google token made for this run; it is never printed.
//
//   node tools/store-upload/play-upload.mjs <package name> <file.aab> <release name>
import { readFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';

export const TRACK = 'internal';
export const STATUS = 'draft';
const API = 'https://androidpublisher.googleapis.com';

async function call(fetcher, what, url, options) {
  const res = await fetcher(url, options);
  if (res.ok) return res.json();
  const reason = (await res.json().catch(() => null))?.error;
  const hint = res.status === 404 ? ' The app must exist in Play Console, and its first file must be uploaded there by hand.'
    : res.status === 401 || res.status === 403 ? ' Invite the service account in Play Console > Users and permissions, for this app.' : '';
  throw new Error(`${what} failed (${res.status}): ${reason?.message ?? reason ?? 'no reason given'}.${hint}`);
}

export async function upload({ token, packageName, file, name, fetcher = fetch }) {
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
    if (!process.env.PLAY_ACCESS_TOKEN) throw new Error('No Google sign-in for this run.');
    const code = await upload({ token: process.env.PLAY_ACCESS_TOKEN, packageName, file: await readFile(path), name });
    console.log(`::notice title=Google Play::${packageName} build ${code} is a draft in Internal testing. Nobody gets it until you roll it out in Play Console.`);
  } catch (e) {
    console.log(`::error title=Google Play upload::${e.message}`);
    process.exit(1);
  }
}
