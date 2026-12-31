<?php

namespace App\Http\Controllers;

use App\Models\{AuditLog, Client, ClientLink};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ClientLinkController extends Controller
{
    public function save(Request $r, Client $client)
    {
        abort_unless(Client::query()->visibleTo($r->user())->whereKey($client->id)->exists(), 404);
        $in = $r->validate(['links' => 'required|array', 'links.*' => 'nullable|string|max:255'])['links'];
        $was = ClientLink::of($client->id); $new = [];
        foreach (ClientLink::KINDS as $kind => $name) {
            $url = array_key_exists($kind, $in) ? trim((string) $in[$kind]) : ($was[$kind] ?? '');
            if ($url !== '' && !ClientLink::fits($kind, $url)) throw ValidationException::withMessages(["links.$kind" => "The $name link must start with https:// and be a page on $name."]);
            $new[$kind] = $url;
        }
        foreach ($new as $kind => $url) {
            if ($url === ($was[$kind] ?? '')) continue;
            $url === '' ? ClientLink::where('client_id', $client->id)->where('kind', $kind)->delete() : ClientLink::updateOrCreate(['client_id' => $client->id, 'kind' => $kind], ['url' => $url]);
            AuditLog::record('client.link_saved', $client, ['kind' => $kind, 'before' => $was[$kind] ?? null, 'after' => $url ?: null]);
        }
        return back()->with('ok', 'Links saved.');
    }
}
