#!/usr/bin/env bash
# Opens the exact Google Play file on an emulated phone and checks that it reaches the sign-in screen.
# usage: opens.sh <file.aab> <android api level> <words on the first screen>   (needs a Linux machine with /dev/kvm)
set -uo pipefail
AAB=$1; API=$2; WORDS=$3; W=$(mktemp -d); SDK=${ANDROID_HOME:?}; export ANDROID_AVD_HOME=$W/avd; mkdir -p "$ANDROID_AVD_HOME"
export PATH=$SDK/cmdline-tools/latest/bin:$SDK/platform-tools:$SDK/emulator:$PATH
IMG="system-images;android-$API;google_apis;x86_64"
yes 2>/dev/null | sdkmanager --licenses >/dev/null 2>&1
sdkmanager --install platform-tools emulator "$IMG" >"$W/sdk.txt" 2>&1 || { tail -5 "$W/sdk.txt"; exit 1; }
curl -sSfL -o "$W/bundletool.jar" https://github.com/google/bundletool/releases/download/1.18.1/bundletool-all-1.18.1.jar || exit 1
keytool -genkeypair -keystore "$W/k" -storepass android -keypass android -alias a -dname CN=check -keyalg RSA -validity 9 2>/dev/null
echo no | avdmanager create avd -n check -k "$IMG" -d pixel_6 >/dev/null || exit 1
emulator -avd check -no-window -no-audio -no-boot-anim -no-snapshot -gpu swiftshader_indirect -memory 3072 >"$W/emu.txt" 2>&1 & EMU=$!
trap 'kill $EMU 2>/dev/null' EXIT
timeout 300 adb wait-for-device shell 'while [ "$(getprop sys.boot_completed)" != 1 ]; do sleep 2; done' || { tail -20 "$W/emu.txt"; echo "::error::The emulated phone did not start"; exit 1; }
sleep 15; echo "Android $(adb shell getprop ro.build.version.release), $(adb shell getprop ro.product.cpu.abilist)"
java -jar "$W/bundletool.jar" build-apks --bundle="$AAB" --output="$W/a.apks" --connected-device --ks="$W/k" --ks-pass=pass:android --key-pass=pass:android --ks-key-alias=a --adb="$SDK/platform-tools/adb" || exit 1
java -jar "$W/bundletool.jar" install-apks --apks="$W/a.apks" --adb="$SDK/platform-tools/adb" || exit 1
PKG=$(java -jar "$W/bundletool.jar" dump manifest --bundle="$AAB" --xpath=/manifest/@package | tr -d '\r\n')
BAD=0
for n in 1 2; do
  adb shell am force-stop "$PKG"; adb logcat -c
  timeout 40 adb shell am start -W -n "$PKG/.MainActivity" | tr '\n' ' '; echo # waits for ever on Android 11 when the app dies
  SEEN=0; for i in $(seq 1 30); do
    timeout 20 adb shell uiautomator dump /sdcard/w.xml >/dev/null 2>&1; T=$(adb shell cat /sdcard/w.xml 2>/dev/null | grep -oE '(text|content-desc)="[^"]+"' | cut -d'"' -f2 | sort -u | tr '\n' '|')
    grep -qiF "$WORDS" <<<"$T" && { SEEN=1; break; }; sleep 2
  done
  # Still there ten seconds later, not only for a moment.
  sleep 10; ALIVE=$(adb shell pidof "$PKG")
  echo "Launch $n on API $API: on screen: $T"
  if [ $SEEN = 1 ] && [ -n "$ALIVE" ]; then echo "Launch $n: OPENED"; else
    BAD=1; echo "::error title=Does not open::API $API, launch $n (words seen: $SEEN, running: ${ALIVE:-no})"
    echo "--- crash log"; adb logcat -d -b crash | tail -120; echo "--- app log"; adb logcat -d '*:E' ReactNativeJS:V AndroidRuntime:V | tail -80
  fi
done
adb exec-out screencap -p > "$W/s.png"; convert "$W/s.png" -resize 360x -quality 70 "$W/s.jpg" 2>/dev/null && { echo "PICTURE-START"; base64 -w 0 "$W/s.jpg"; echo; echo "PICTURE-END"; }
# With SIGN_IN_POS set, the same phone and file carry on: a real sign-in on a practice copy of the POS, or, for the trade app, a look round SPT's public shop.
D=$(dirname "$0")
[ $BAD = 0 ] && [ -n "${SIGN_IN_POS:-}" ] && case "$PKG" in
  com.spt.app*) python3 "$D/trade.py" "$PKG" || BAD=1;;
  *.superadmin) python3 "$D/admin.py" "$SIGN_IN_POS" "$PKG" "${SIGN_IN_CA:?}" || BAD=1;;
  *) python3 "$D/signs-in.py" "$SIGN_IN_POS" "$PKG" "${SIGN_IN_CA:?}" || BAD=1;;
esac
exit $BAD
