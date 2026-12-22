# Ask AI (Soft Access CRM)

Office staff chat with the models on our own VPS at `/ask-ai`. Each person sees only their own chats. The AI sees the chat and the notes at
`/admin/ask-ai`; it can't see CRM records or change anything. The VPS calls the CRM, so no port is opened on the VPS.

## Connect the VPS (once)

1. Copy `vps/ask_ai_worker.py` to the VPS, as the user that runs Ollama tools (not root).
2. `python3 ask_ai_worker.py setup` prints a **fingerprint**. An administrator pastes it at `/admin/ask-ai` and saves. The token stays on the VPS.
3. `python3 ask_ai_worker.py check` should say Ollama answers and "CRM: connected".
4. Keep it running with `~/.config/systemd/user/ask-ai.service`:

       [Unit]
       Description=Ask AI worker
       After=network-online.target

       [Service]
       Environment=ASK_AI_MODEL=deepseek-r1:1.5b
       ExecStart=/usr/bin/python3 %h/ask_ai_worker.py
       Restart=always
       RestartSec=10

       [Install]
       WantedBy=default.target

   then `systemctl --user daemon-reload && systemctl --user enable --now ask-ai` and `sudo loginctl enable-linger $USER`.

To use another model, change `ASK_AI_MODEL` to one shown by `ollama list` and restart. Each answer must finish within four minutes.

## Release and rollback

Release tool: `crmaskaicheck` (read-only), `crmaskai` (backs up the CRM database and the three edited files, installs, checks, undoes itself on failure).
To hide it: untick it at `/admin/ask-ai`. Tests: `files/tests/Feature/AskAiTest.php`, run inside a copy of the CRM.
