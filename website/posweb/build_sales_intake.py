"""Opt-in sales-site build with links to the separately hosted, CSRF-protected enquiry form.

Run only after the central intake has been verified. The ordinary build.py stays untouched.
Supply explicitly approved public HTTPS origins for both the POS and the sales website.
"""
import argparse
import hashlib
import html
from pathlib import Path
import subprocess
import sys
from urllib.parse import urlsplit

parser = argparse.ArgumentParser()
parser.add_argument("--pos", required=True, help="Approved central HTTPS POS origin")
parser.add_argument("--site", required=True, help="Approved HTTPS sales website origin")
parser.add_argument("--trial", action="store_true")
parser.add_argument("--noindex", action="store_true")
parser.add_argument("--email", default="")
parser.add_argument("--phone", default="")
args = parser.parse_args()

def origin(value):
    u = urlsplit(value)
    if u.scheme != "https" or not u.hostname or u.username or u.password or u.path not in ("", "/") or u.query or u.fragment:
        parser.error("Use an HTTPS origin without credentials, path, query or fragment.")
    return value.rstrip("/")

pos, site = origin(args.pos), origin(args.site)
here = Path(__file__).resolve().parent
cmd = [sys.executable, "-I", str(here / "build.py"), "--pos", pos, "--site", site, "--email", args.email, "--phone", args.phone]
if args.trial:
    cmd.append("--trial")
if args.noindex:
    cmd.append("--noindex")
built = subprocess.run(cmd, check=True, capture_output=True, text=True)
for line in built.stdout.splitlines():
    if line.startswith("WARNING:"):
        print(line)
dist = here / "dist"
changes = {}
for name, kind, label in (("contact.html", "enquiry", "Send an enquiry"), ("demo.html", "demo", "Request a demo")):
    path = dist / name
    body = path.read_text(encoding="utf-8")
    marker = '<div class="grid3 mt-l">'
    if body.count(marker) != 1:
        raise RuntimeError(f"Sales site {name} layout changed; review before publication.")
    url = html.escape(pos + "/sales-enquiry?kind=" + kind, quote=True)
    cta = f'<p class="center mt-l"><a class="btn btn-p" href="{url}">{label}</a></p>'
    changes[path] = body.replace(marker, cta + marker, 1)
for path, body in changes.items():
    path.write_text(body, encoding="utf-8")
for path in sorted(p for p in dist.rglob("*") if p.is_file()):
    print(hashlib.sha256(path.read_bytes()).hexdigest(), path.relative_to(dist).as_posix())
