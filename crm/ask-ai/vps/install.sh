#!/usr/bin/env bash
# Sets up the Ask AI worker on the VPS that runs Ollama. Safe to run again. Prints a fingerprint, never the token.
#   bash install.sh [model]
# It adds one file, one token file and one user service. It opens no port and changes nothing in Ollama.
set -euo pipefail
[ "$(id -u)" != 0 ] || { echo "Run this as an ordinary user, not root."; exit 1; }
export OLLAMA_URL="${OLLAMA_URL:-http://127.0.0.1:38091}" ASK_AI_MODEL="${1:-deepseek-r1:1.5b}"
[[ "$ASK_AI_MODEL" =~ ^[A-Za-z0-9._:/-]+$ && "$OLLAMA_URL" =~ ^http://(127\.0\.0\.1|localhost):[0-9]+$ ]] || { echo "Unexpected model name or Ollama address."; exit 1; }
D="$HOME/ask-ai"; mkdir -p "$D"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" && pwd)"
if [ -f "$HERE/ask_ai_worker.py" ]; then [ "$HERE" = "$D" ] || cp "$HERE/ask_ai_worker.py" "$D/"
else echo "Put ask_ai_worker.py next to this file first."; exit 1; fi

echo "== Ollama at $OLLAMA_URL"
MODELS=$(curl -fsS -m 10 "$OLLAMA_URL/api/tags" | python3 -c 'import json,sys; print("\n".join(m["name"] for m in json.load(sys.stdin)["models"]))') || { echo "Ollama did not answer there."; exit 1; }
echo "models here:"; echo "$MODELS" | sed 's/^/  /'
echo "$MODELS" | grep -qxF "$ASK_AI_MODEL" || { echo "$ASK_AI_MODEL is not installed. Run again with one from the list: bash install.sh MODEL"; exit 1; }

echo "== service"
mkdir -p "$HOME/.config/systemd/user"
cat > "$HOME/.config/systemd/user/ask-ai.service" <<U
[Unit]
Description=Ask AI worker (Soft Access CRM)
After=network-online.target

[Service]
Environment=ASK_AI_MODEL=$ASK_AI_MODEL OLLAMA_URL=$OLLAMA_URL
ExecStart=$(command -v python3) %h/ask-ai/ask_ai_worker.py
Restart=always
RestartSec=10

[Install]
WantedBy=default.target
U
python3 "$D/ask_ai_worker.py" setup
export XDG_RUNTIME_DIR="${XDG_RUNTIME_DIR:-/run/user/$(id -u)}"
systemctl --user daemon-reload && systemctl --user enable ask-ai && systemctl --user restart ask-ai
[ "$(loginctl show-user "$USER" -p Linger --value 2>/dev/null)" = yes ] || loginctl enable-linger "$USER" 2>/dev/null || echo "To keep it running after you sign out: sudo loginctl enable-linger $USER"
echo "Service: $(systemctl --user is-active ask-ai). It starts answering within a minute of the fingerprint being saved in the CRM."
