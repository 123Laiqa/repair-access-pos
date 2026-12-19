<?php

namespace App\Http\Controllers;

use App\Services\RaCardTerminals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class RaCardTerminalController extends RaOperationsController
{
    public function index(Request $request, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner']);
        $list = $terminals->terminals($shop)->map(fn ($t) => (object) ['row' => $t, 'settings' => $terminals->maskedSettings($t)]);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
        return response()->view('ra.operations.card_terminals', ['terminals' => $list, 'branches' => $branches, 'providers' => RaCardTerminals::providers(), 'labels' => RaCardTerminals::labels(),
            'readers' => session('readers')])->header('Cache-Control', 'private, no-store');
    }

    private function input(Request $request, int $shop): array
    {
        $data = $request->validate([
            'provider' => ['required', \Illuminate\Validation\Rule::in(array_keys(RaCardTerminals::providers()))], 'name' => 'nullable|string|max:80',
            'terminal_id' => 'nullable|string|max:64',
            'location_id' => 'nullable|string|max:64',
            'ra_branch_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('ra_branches', 'id')->where('ra_shop_id', $shop)],
            'api_key' => 'nullable|string|max:300', 'merchant_code' => 'nullable|string|max:40', 'affiliate_key' => 'nullable|string|max:300',
            'app_id' => 'nullable|string|max:120', 'paypoint_ref' => 'nullable|string|max:20', 'pos_id' => 'nullable|alpha_num|size:6',
            'pos_reference' => 'nullable|alpha_num|max:15', 'sandbox' => 'nullable|boolean', 'active' => 'nullable|boolean',
        ]);
        $data['active'] = $request->boolean('active', true);
        return $data;
    }

    public function store(Request $request, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner']);
        $terminals->save($shop, (int) $request->user()->id, $this->input($request, $shop));
        return back()->with('message', 'Terminal saved.');
    }

    public function update(Request $request, int $id, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner']);
        $terminals->save($shop, (int) $request->user()->id, $this->input($request, $shop), $id);
        return back()->with('message', 'Terminal updated.');
    }

    public function readers(Request $request, int $id, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner']);
        $terminal = $terminals->terminal($shop, $id);
        if ($terminal->provider === 'stripe') {
            $list = $terminals->stripeReaders($terminal);
            return back()->with('message', 'Connected to Stripe. '.count($list).' reader(s) found.')->with('readers', [$id => $list]);
        }
        if ($terminal->provider === 'square') {
            $list = $terminals->squareDevices($terminal);
            return back()->with('message', 'Connected to Square. '.count($list).' Terminal(s) found.')->with('readers', [$id => $list]);
        }
        if ($terminal->provider === 'dojo') {
            $list = $terminals->dojoTerminals($terminal);
            return back()->with('message', 'Connected to Dojo. '.count($list).' terminal(s) found.')->with('readers', [$id => $list]);
        }
        $readers = $terminals->sumupReaders($terminal);
        return back()->with('message', 'Connected to SumUp. '.count($readers).' reader(s) found.')->with('readers', [$id => $readers]);
    }

    public function pair(Request $request, int $id, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner']);
        $data = $request->validate(['pairing_code' => 'required|string|max:12', 'reader_name' => 'nullable|string|max:64']);
        $terminals->sumupPair($shop, $terminals->terminal($shop, $id), $data['pairing_code'], (string) ($data['reader_name'] ?? ''));
        return back()->with('message', 'Solo reader paired.');
    }

    /** Worldpay POS registration happens in the browser; it hands the licence key back to be stored encrypted. */
    public function worldpayLicence(Request $request, int $id, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner']);
        $key = $request->validate(['license_key' => 'required|string|min:1|max:2000'])['license_key'];
        $terminal = $terminals->terminal($shop, $id);
        abort_unless($terminal->provider === 'worldpay', 422);
        $s = $terminals->settings($terminal);
        $s['license_key'] = $key;
        DB::table('ra_card_terminals')->where('id', $id)->update(['encrypted_settings' => Crypt::encryptString(json_encode($s, JSON_THROW_ON_ERROR)), 'updated_at' => now()]);
        return response()->json(['saved' => true]);
    }

    // ---- Till ----

    public function start(Request $request, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $data = $request->validate(['terminal_id' => 'required|integer', 'branch_id' => 'required|integer', 'amount' => 'required|integer|min:1|max:99999999']);
        $this->branch($request, (int) $data['branch_id'], ['owner', 'manager', 'cashier']);
        return response()->json($terminals->start($shop, (int) $data['branch_id'], (int) $request->user()->id, (int) $data['terminal_id'], (int) $data['amount']));
    }

    public function status(Request $request, int $id, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        return response()->json($terminals->status($shop, $id))->header('Cache-Control', 'no-store');
    }

    public function cancel(Request $request, int $id, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $terminals->cancel($shop, $id);
        return response()->json($terminals->status($shop, $id));
    }

    public function worldpayResult(Request $request, int $id, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $result = $request->validate(['result' => 'required|array'])['result'];
        return response()->json($terminals->worldpayResult($shop, $id, $result));
    }

    /** Dojo asked for a signature check; the cashier compared it with the card. */
    public function dojoSignature(Request $request, int $id, RaCardTerminals $terminals)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $accepted = $request->validate(['accepted' => 'required|boolean'])['accepted'];
        return response()->json($terminals->dojoSignature($shop, (int) $request->user()->id, $id, (bool) $accepted));
    }

    public function dojoWebhook(Request $request, string $token, RaCardTerminals $terminals)
    {
        if (strlen($request->getContent()) < 65536) {
            $terminals->dojoWebhook($token, (array) $request->json()->all());
        }
        return response()->noContent();
    }

    public function sumupWebhook(Request $request, string $token, RaCardTerminals $terminals)
    {
        if (strlen($request->getContent()) < 65536) {
            $terminals->sumupWebhook($token, (array) $request->json()->all());
        }
        return response()->noContent();
    }
}
