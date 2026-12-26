# Sending our apps to Google Play and TestFlight

One set-up for every app in `mobile/`. **Actions > App builds > Run workflow** on `main`, choose the app, tick `send_to_testing`.

- The staff app is first opened on emulated phones; it is not sent if it does not reach sign-in. To check an earlier file only, fill in `check_run`.
- Android (`android_store` ticked): a **draft** in Play Console > Internal testing. A person presses "Roll out".
- iPhone (`ios` ticked): TestFlight, marked **internal testing only**. Apple doesn't allow such a build into the App Store.

Nothing goes to review or to the public from here. A public release needs the owner's yes and its own change to this workflow.

## Secrets the owner adds
GitHub > Settings > Secrets and variables > Actions. Never in a chat, an issue or a file in this repository (it is public).

| Secret | What it is |
|---|---|
| `APPLE_API_KEY_P8` | The whole text of the `.p8` file. Apple lets it be downloaded once. Access: **Admin**, because a lower role can't use Apple's own signing |
| `APPLE_API_KEY_ID`, `APPLE_API_ISSUER_ID` | Shown beside the key in App Store Connect > Users and Access > Integrations > Team Keys |
| `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD` | Upload key, from the owner's hosting folder `ra-upload-key` |

`APPLE_API_KEY_P8` replaces the four certificate and profile secrets for store builds. Those still sign ad-hoc builds, if they exist.

## Google Play needs no secret
GitHub proves to Google who it is on each run, and gets a pass that lasts 30 minutes. Made on 26 Dec 2026 with the owner's yes, in the Google Cloud project `github-app-uploads` (no billing). All six steps are done for the first app, **Repair Access** (`uk.co.repairaccess.staff`). For another app, repeat step 5 only:

1. In Google Cloud: switch on **Google Play Android Developer API** and **IAM Service Account Credentials API**.
2. A service account with no roles in the project and no key.
3. A Workload Identity pool and provider for `https://token.actions.githubusercontent.com`, with the condition
   `assertion.repository_id == '1480494207' && assertion.ref == 'refs/heads/main'`. No other repository or branch can use it.
4. Let only that repository act as the service account (role **Workload Identity User**).
5. Play Console > Users and permissions: invite the service account's email, for the chosen app only, with **Release apps to testing tracks**.
6. Put the provider's full name and the service account's email in `PLAY_IDENTITY_PROVIDER` and `PLAY_SERVICE_ACCOUNT` in `app-builds.yml`. They are names, not secrets.

## Once for each new app
1. The owner chooses the name and the id. The id can never change after the first upload.
2. Play Console > Create app, then upload the first `.aab` by hand in Internal testing. Google accepts later ones from the workflow.
3. App Store Connect > Apps > New App with the same id. The owner answers Apple's and Google's declarations.
4. Add testers: Play Console > Internal testing > Testers, and App Store Connect > TestFlight > Internal testing.

## Undo
Delete the Apple key in App Store Connect, or the service account in Google Cloud. Uploads stop at once, and apps already installed keep working.
