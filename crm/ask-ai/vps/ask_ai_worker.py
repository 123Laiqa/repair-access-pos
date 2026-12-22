#!/usr/bin/env python3
"""Answers "Ask AI" questions from the Soft Access CRM with the local Ollama. Python 3.8+, nothing to install.

It only calls out: to the CRM for questions and to Ollama on this machine. Do not open an Ollama port to the internet.

  python3 ask_ai_worker.py setup    make a token here, print only its fingerprint (paste that in the CRM)
  python3 ask_ai_worker.py check    test Ollama and the CRM connection
  python3 ask_ai_worker.py          run

Settings (environment): ASK_AI_MODEL (default deepseek-r1:1.5b), ASK_AI_CRM, OLLAMA_URL, ASK_AI_TOKEN_FILE.
"""
import hashlib, json, os, secrets, sys, time, urllib.error, urllib.request, uuid

CRM = os.environ.get("ASK_AI_CRM", "https://crm.phonelabsburnley.co.uk").rstrip("/")
OLLAMA = os.environ.get("OLLAMA_URL", "http://127.0.0.1:11434").rstrip("/")
MODEL = os.environ.get("ASK_AI_MODEL", "deepseek-r1:1.5b")
TOKEN_FILE = os.path.expanduser(os.environ.get("ASK_AI_TOKEN_FILE", "~/.ask-ai-token"))


def post(url, body, headers=None, timeout=30):
    req = urllib.request.Request(url, json.dumps(body).encode(), {"Content-Type": "application/json", "Accept": "application/json",
                                 "User-Agent": "ask-ai-worker/1", **(headers or {})})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        data = r.read()
        return r.status, json.loads(data) if data else None


def token():
    try:
        with open(TOKEN_FILE) as f:
            return f.read().strip()
    except FileNotFoundError:
        sys.exit("No token yet. Run: python3 ask_ai_worker.py setup")


def crm(path, body):
    return post(f"{CRM}/api/v1/ask-ai/{path}", body, {"Authorization": "Bearer " + token()})


def ollama(messages):
    # Four minutes, inside the CRM's six-minute hold on a question.
    _, d = post(f"{OLLAMA}/api/chat", {"model": MODEL, "messages": messages, "stream": False}, timeout=240)
    return d["message"]["content"]


def setup():
    if not os.path.exists(TOKEN_FILE):
        fd = os.open(TOKEN_FILE, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(fd, "w") as f:
            f.write("askai_" + secrets.token_hex(32))
    print("Fingerprint (safe to share):", hashlib.sha256(token().encode()).hexdigest())
    print(f"Paste it at {CRM}/admin/ask-ai and tick the box. The token stays in {TOKEN_FILE}.")


def check():
    ok = True
    try:
        print(f"Ollama ({MODEL}):", ollama([{"role": "user", "content": "Say hello in five words."}])[-200:].strip())
    except Exception as e:
        ok = False; print("Ollama: FAILED", e)
    try:
        with_code = post(f"{CRM}/api/v1/ask-ai/claim", {}, {"Authorization": "Bearer " + token()})
        print("CRM: unexpected answer", with_code[0]); ok = False
    except urllib.error.HTTPError as e:
        # The token is checked before the request, so 422 means it was accepted and nothing was collected.
        print("CRM:", {422: "connected", 401: "FAILED, wrong fingerprint in the CRM", 404: "FAILED, Ask AI is off or no fingerprint is saved"}.get(e.code, f"FAILED {e.code}"))
        ok = ok and e.code == 422
    except Exception as e:
        ok = False; print("CRM: FAILED", e)
    sys.exit(0 if ok else 1)


def one():
    """Handles one question. True if there was one."""
    run = str(uuid.uuid4())
    status, job = crm("claim", {"run_id": run})
    if status == 204 or not job:
        return False
    try:
        text = ollama(job["messages"])
    except Exception as e:
        print("Ollama failed:", type(e).__name__, flush=True)
        text = None
    for wait in (0, 3, 10):
        time.sleep(wait)
        try:
            crm(f"{job['id']}/answer", {"run_id": run, "text": text, "model": MODEL})
            print("question", job["id"], "answered" if text else "failed", flush=True)  # never the words themselves
            break
        except urllib.error.HTTPError as e:
            print("CRM refused the answer:", e.code, flush=True)
            if e.code < 500:
                break
        except Exception as e:
            print("CRM not reached:", type(e).__name__, flush=True)
    return True


def run():
    token()
    print("Ask AI worker started with", MODEL, flush=True)
    pause = 3
    while True:
        try:
            busy = one()
            pause = 3
            if not busy:
                time.sleep(3)
        except KeyboardInterrupt:
            return
        except Exception as e:
            pause = min(pause * 2, 60)
            print("CRM not ready:", getattr(e, "code", type(e).__name__), f"- trying again in {pause}s", flush=True)
            time.sleep(pause)


if __name__ == "__main__":
    {"setup": setup, "check": check}.get(sys.argv[1] if len(sys.argv) > 1 else "", run)()
