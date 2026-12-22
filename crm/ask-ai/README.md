# Ask AI (Soft Access CRM)

Office staff chat with the models on our own VPS at `/ask-ai`. Each person sees only their own chats. The AI sees the chat and the notes at
`/admin/ask-ai`; it can't see CRM records or change anything. The VPS calls the CRM, so no port is opened on the VPS.

## Connect the VPS (once)

As the ordinary user on the VPS (not root):

    mkdir -p ~/ask-ai && cd ~/ask-ai
    B=https://raw.githubusercontent.com/123Laiqa/repair-access-pos/main/crm/ask-ai/vps
    curl -fsSO $B/ask_ai_worker.py && curl -fsSO $B/install.sh && bash install.sh

It lists the models, starts the worker and prints a **fingerprint**. Save that at `/admin/ask-ai`, or with the release tool's `crmaskaikey`.
The token stays on the VPS. Then `OLLAMA_URL=http://127.0.0.1:38091 python3 ask_ai_worker.py check` should end with "CRM: connected".

For another model: `bash install.sh MODEL`, with a name from the list. Each answer must finish within four minutes.
To remove it: `systemctl --user disable --now ask-ai`.

## Release and rollback

Release tool: `crmaskaicheck` (read-only), `crmaskai` (backs up the CRM database and the three edited files, installs, checks, undoes itself on failure).
To hide it: untick it at `/admin/ask-ai`. Tests: `files/tests/Feature/AskAiTest.php`, run inside a copy of the CRM.
