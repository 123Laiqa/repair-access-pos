#!/usr/bin/env python3
"""Repair Access print agent.

Collects print jobs for one branch from the POS and sends them to a receipt printer on the shop's network.
Uses only the Python 3 standard library. The POS never connects into the shop; this program asks the POS for work.

  python3 ra_print_agent.py --server https://pos.example.co.uk --key-file print-agent-key.txt --printer tcp://192.168.1.50:9100
  --printer lp:NAME        send to a printer installed on a Mac or Linux computer (uses `lp -o raw`)
  --printer folder:PATH    save each job as a text file instead of printing (for checking)
  --once                   check for jobs one time and stop
"""
import argparse, json, os, socket, subprocess, sys, time, urllib.error, urllib.request

VERSION = "1.0"
ESC_INIT = b"\x1b@"
CUT = b"\n\n\n\n\x1dV\x01"


def api(server, key, method, path, body=None):
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(server + path, data=data, method=method, headers={
        "Authorization": "Bearer " + key, "Accept": "application/json", "Content-Type": "application/json",
        "X-Agent-Version": VERSION, "User-Agent": "RepairAccess-PrintAgent/" + VERSION})
    with urllib.request.urlopen(req, timeout=20) as res:
        return json.loads(res.read().decode() or "{}")


def to_printer_bytes(text, cut):
    body = text.replace("\r\n", "\n").encode("cp437", errors="replace")
    return ESC_INIT + body + (CUT if cut else b"\n")


def send(printer, job):
    raw = to_printer_bytes(job["text"], job.get("cut", True))
    kind, _, target = printer.partition(":")
    if kind == "tcp":
        host, _, port = target.lstrip("/").rpartition(":")
        with socket.create_connection((host, int(port or 9100)), timeout=10) as s:
            s.sendall(raw)
    elif kind == "lp":
        subprocess.run(["lp", "-d", target, "-o", "raw"], input=raw, check=True, timeout=30)
    elif kind == "folder":
        os.makedirs(target, exist_ok=True)
        with open(os.path.join(target, "job-%d-%s.txt" % (job["id"], job["kind"])), "w", encoding="utf-8") as f:
            f.write(job["text"])
    else:
        raise ValueError("Unknown printer type. Use tcp://HOST:PORT, lp:NAME or folder:PATH.")


def main():
    p = argparse.ArgumentParser(description="Repair Access print agent")
    p.add_argument("--server", required=True, help="Your POS address, for example https://pos.yourshop.co.uk")
    p.add_argument("--key-file", required=True, help="File holding the print agent key")
    p.add_argument("--printer", required=True)
    p.add_argument("--once", action="store_true")
    a = p.parse_args()
    server = a.server.rstrip("/")
    if not server.startswith("https://") and not server.startswith("http://localhost"):
        sys.exit("The server address must start with https://")
    with open(a.key_file, encoding="utf-8") as f:
        key = f.read().strip()
    print("Repair Access print agent %s. Waiting for print jobs..." % VERSION, flush=True)
    wait = 3
    while True:
        try:
            got = api(server, key, "GET", "/pos/print-agent/api/jobs")
            wait = int(got.get("poll_seconds", 3))
            for job in got.get("jobs", []):
                try:
                    send(a.printer, job)
                    api(server, key, "POST", "/pos/print-agent/api/jobs/%d" % job["id"], {"status": "printed"})
                    print("Printed job %d (%s)" % (job["id"], job["kind"]), flush=True)
                except Exception as e:  # the POS puts the job back in the queue, up to 3 tries
                    api(server, key, "POST", "/pos/print-agent/api/jobs/%d" % job["id"], {"status": "failed", "error": str(e)[:300]})
                    print("Job %d failed: %s" % (job["id"], e), flush=True)
        except urllib.error.HTTPError as e:
            if e.code == 401:
                sys.exit("The POS refused this key. Add the computer again in Print agent and use the new key.")
            print("POS answered %s; trying again shortly." % e.code, flush=True)
            wait = 15
        except Exception as e:
            print("Can't reach the POS (%s); trying again shortly." % e, flush=True)
            wait = 15
        if a.once:
            return
        time.sleep(max(1, min(wait, 60)))


if __name__ == "__main__":
    main()
