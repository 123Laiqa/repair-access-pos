<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\User;
use App\Services\PhoneScreens;
use App\Services\WorkTaskService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PhoneController extends Controller
{
    public function menu(Request $r) { return view('phone.menu', ['groups' => PhoneScreens::menu($r->user())]); }

    public function give(Request $r)
    {
        return view('phone.give', ['staff' => User::where('status', 'active')->where('id', '!=', $r->user()->id)->orderBy('name')->get(['id', 'name']),
            'clients' => Client::query()->visibleTo($r->user())->where('status', '!=', 'ended')->get()->sortBy(fn ($c) => mb_strtolower($c->displayName()))->values(),
            'times' => PhoneScreens::times()]);
    }

    public function store(Request $r, WorkTaskService $work)
    {
        $d = $r->validate(['owner_user_id' => ['required', Rule::exists('users', 'id')->where('status', 'active')], 'job' => 'required|string|max:5000',
            'client_id' => 'nullable|integer', 'when' => 'required|string|max:20', 'pick' => 'nullable|required_if:when,pick|date_format:Y-m-d\TH:i', 'check' => 'nullable|boolean'],
            ['owner_user_id.required' => 'Choose who it is for.', 'job.required' => 'Type what needs doing.', 'pick.required_if' => 'Pick a day and time.']);
        $tz = config('crm.office_timezone');
        $due = $d['when'] === 'pick' ? Carbon::createFromFormat('Y-m-d\TH:i', $d['pick'], $tz) : (PhoneScreens::times()[$d['when']]['at'] ?? null);
        if (!$due || $due->isPast()) return back()->withInput()->withErrors(['pick' => 'That time has passed. Pick a later one.']);
        $client = empty($d['client_id']) ? null : Client::query()->visibleTo($r->user())->findOrFail($d['client_id']);
        $owner = User::findOrFail($d['owner_user_id']);
        $work->give($r->user(), $owner, $d['job'], $client, $due->utc(), (bool) ($d['check'] ?? false));
        return redirect()->route('work.index', $due->copy()->timezone($tz)->isSameDay(now($tz)) ? [] : ['p' => 'next'])
            ->with('ok', 'Given to '.PhoneScreens::first($owner).', by '.PhoneScreens::when($due).'.');
    }
}
