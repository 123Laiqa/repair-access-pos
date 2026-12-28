@extends('ra.layout')
@section('title', 'POS AI chat')
@section('topbar', 'POS AI chat')
@section('content')
<h1>POS AI chat</h1>
<p class="sub">{{ $shopName }} · Feature settings for this shop</p>
<p><a href="{{ route('ra.features.shop') }}">Plugins</a></p>

<section class="card" style="max-width:740px">
    <div id="ai-messages" role="log" aria-live="polite" aria-relevant="additions"></div>
    <form id="ai-message-form">
        @csrf
        <label for="ai-message">Ask how to do something, ask about features or request a change</label>
        <textarea id="ai-message" rows="3" maxlength="600" required placeholder="For example, turn off retail repairs and turn on device sales."></textarea>
        <button class="btn" type="submit">Send</button>
    </form>
</section>
@php
    $chatPath = route('ra.ai-feature-chat.index', [], false);
    $featureNames = array_map(fn ($feature) => $feature['name'], \App\Support\RaShopFeatures::DEFINITIONS);
@endphp
<script>
(() => {
    const base = @json($chatPath);
    const featureNames = @json($featureNames);
    const form = document.getElementById('ai-message-form');
    const input = document.getElementById('ai-message');
    const messages = document.getElementById('ai-messages');
    const send = form.querySelector('button');
    const headers = {'Accept': 'application/json', 'Content-Type': 'application/json',
        'X-CSRF-TOKEN': form.elements._token.value};

    function line(parent, text, tag = 'p') {
        const node = document.createElement(tag);
        node.textContent = text;
        parent.append(node);
        return node;
    }

    async function call(path, body) {
        const response = await fetch(base + path, {
            method: body === undefined ? 'GET' : 'POST', credentials: 'same-origin', headers,
            cache: 'no-store', body: body === undefined ? undefined : JSON.stringify(body),
        });
        const data = await response.json();
        if (!response.ok) throw Error(data.message || 'The POS could not complete this request.');
        return data;
    }

    const label = (enabled) => enabled ? 'On' : 'Off';
    function showResult(id, data, result) {
        if (data.status === 'inspect') {
            line(result, 'Current feature settings', 'strong');
            const list = result.appendChild(document.createElement('ul'));
            for (const feature of Object.values(data.features)) {
                const state = !feature.entitled ? 'Requires plan access'
                    : feature.paused_by.length ? 'Paused by ' + feature.paused_by.join(', ') : label(feature.enabled);
                line(list, feature.name + ' · ' + state + '. ' + feature.description, 'li');
            }
            return;
        }
        if (data.status === 'answer') {
            line(result, data.text).style.whiteSpace = 'pre-line';
            return;
        }
        if (data.status !== 'review') {
            const replies = {
                clarify: 'Tell me the exact feature and whether you want it switched on or off. “Trade repair services” and “Wholesale marketplace” are separate features.',
                unsupported: 'This chat manages POS feature switches. For a list, ask which features are enabled.',
                offline: 'Local Ollama did not return a usable result. Try again when the Paperclip worker is ready.',
                expired: 'The request expired before it was completed. Check that Paperclip and Ollama are running, then retry.',
            };
            line(result, replies[data.status] || 'This request was already processed.');
            return;
        }

        const preview = data.preview;
        const list = result.appendChild(document.createElement('ul'));
        let needsPlan = false;
        for (const feature of Object.values(preview.features)) {
            const locked = feature.desired && !feature.entitled;
            needsPlan ||= locked;
            const effect = locked ? 'Requires Super Admin plan access'
                : feature.paused_by.length ? 'Stays paused until ' + feature.paused_by.join(', ') + ' is on'
                : label(feature.current) + ' → ' + label(feature.effective);
            line(list, feature.name + ' · ' + effect + '. ' + feature.description, 'li');
        }
        if (preview.paused.length) line(result, 'Also pauses ' + preview.paused.map(key => featureNames[key]).join(', ') + '.');
        if (preview.resumed.length) line(result, 'Also resumes ' + preview.resumed.map(key => featureNames[key]).join(', ') + '.');
        if (needsPlan) {
            line(result, 'Ask Super Admin to enable the listed features for your plan, or send a request for the other changes only.');
            return;
        }
        const confirm = line(result, 'Apply these changes', 'button');
        confirm.className = 'btn';
        confirm.type = 'button';
        confirm.addEventListener('click', async () => {
            confirm.disabled = true;
            try {
                await call('/' + id + '/apply', {});
                confirm.remove();
                line(result, 'Applied to this shop and saved in the POS audit log.');
            } catch (error) {
                confirm.disabled = false;
                line(result, error.message);
            }
        });
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = input.value.trim();
        if (!message) return;
        send.disabled = true;
        line(messages, 'You · ' + message);
        const result = messages.appendChild(document.createElement('section'));
        const pending = line(result, 'Waiting for Paperclip…');
        try {
            const {id} = await call('', {message});
            input.value = '';
            const deadline = Date.now() + 365000;
            let state;
            do {
                await new Promise(resolve => setTimeout(resolve, 3000));
                state = await call('/' + id);
                pending.textContent = state.status === 'running' ? 'Ollama is reading your request…' : 'Waiting for Paperclip…';
            } while (['queued', 'running'].includes(state.status) && Date.now() < deadline);
            pending.remove();
            showResult(id, ['queued', 'running'].includes(state.status) ? {status: 'expired'} : state, result);
        } catch (error) {
            pending.remove();
            line(result, error.message);
        } finally {
            send.disabled = false;
        }
    });
})();
</script>
@endsection
