# Sending our apps to Google Play and TestFlight

One set-up for every app in `mobile/`. **Actions > App builds > Run workflow**, choose the app, tick `send_to_testing`.

- Android (`android_store` ticked): a **draft** in Play Console > Internal testing. A person presses "Roll out".
- iPhone (`ios` ticked): TestFlight, marked **internal testing only**. Apple doesn't allow such a build into the App Store.

Nothing goes to review or to the public from here. A public release needs the owner's yes and its own change to this workflow.

## Secrets the owner adds
GitHub > Settings > Secrets and variables > Actions. Never in a chat, an issue or a file in this repository (it is public).

| Secret | What it is |
|---|---|
| `APPLE_TEAM_ID` | Apple Developer > Membership details > Team ID |
| `APPLE_API_KEY_ID`, `APPLE_API_ISSUER_ID` | Shown beside the key in App Store Connect > Users and Access > Integrations > App Store Connect API > Team Keys |
| `APPLE_API_KEY_P8` | The whole text of the `.p8` file. Access: **Admin** (a lower one can't sign). Apple lets it be downloaded once |
| `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD` | Upload key, from the owner's hosting folder `ra-upload-key` |
| `PLAY_SERVICE_ACCOUNT_JSON` | The whole JSON key of a Google Cloud service account, with the Google Play Android Developer API switched on in its project |

`APPLE_API_KEY_P8` replaces the four certificate and profile secrets for store builds. Those still sign ad-hoc builds, if they exist.
SPT's own app (`spt-trade`) uses `SPT_PLAY_SERVICE_ACCOUNT_JSON` and SPT's own upload key.

In Play Console > Users and permissions, invite the service account's email with access to the app and **Release apps to testing tracks** only.

## Once for each new app
1. The owner chooses the name and the id. The id can never change after the first upload.
2. Play Console > Create app, then upload the first `.aab` by hand in Internal testing. Google accepts later ones from the workflow.
3. App Store Connect > Apps > New App with the same id. The owner answers Apple's and Google's declarations.
4. Add testers: Play Console > Internal testing > Testers, and App Store Connect > TestFlight > Internal testing.

## Undo
Delete the Apple key in App Store Connect, or the service account in Google Cloud. Uploads stop at once, and apps already installed keep working.
