<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/** The CRM on a phone: bottom menu, quick buttons, tasks. Only shows what the person can already open. */
class PhoneScreens
{
    private const SCREENS = ['dashboard' => 'phone.home', 'work.index' => 'phone.tasks', 'work.show' => 'phone.task'];

    /** The phone version of this page, if it has one. The computer version is left as it is. */
    public static function screen(): ?string { return self::SCREENS[request()->route()?->getName() ?? ''] ?? null; }

    public static function boss(User $u): bool { return $u->can_('team.workload'); }
    public static function first(?User $u): string { return $u ? strtok($u->name, ' ') : 'No one'; }
    public static function colour(?User $u): string { return ['#7c3aed', '#0e7490', '#be185d', '#4d7c0f'][($u->id ?? 0) % 4]; }
    private static function tz(): string { return config('crm.office_timezone'); }

    public static function clock(Carbon $at): string { $at = $at->copy()->timezone(self::tz()); return $at->format($at->minute ? 'g:i A' : 'g A'); }

    public static function when(Carbon $at): string
    {
        $d = $at->copy()->timezone(self::tz()); $now = now(self::tz());
        $day = $d->isSameDay($now) ? 'today' : ($d->isSameDay($now->copy()->addDay()) ? 'tomorrow' : $d->format('D j M'));
        return $day.', '.self::clock($at);
    }

    /** The two ready times on Give a task. Late in the day the first one moves on. */
    public static function times(): array
    {
        $now = now(self::tz()); $out = [];
        foreach ([16, 18, 21] as $h) {
            $at = $now->copy()->setTime($h, 0);
            if ($at->gt($now->copy()->addMinutes(30))) { $out['today'] = ['label' => 'Today, '.self::clock($at), 'at' => $at]; break; }
        }
        return $out + ['tomorrow' => ['label' => 'Tomorrow', 'at' => $now->copy()->addDay()->setTime(16, 0)]];
    }

    private static function endOfToday(): Carbon { return now(self::tz())->endOfDay()->utc(); }
    private static function startOfToday(): Carbon { return now(self::tz())->startOfDay()->utc(); }

    /** Work due by the end of today or just given, plus what was finished today. */
    public static function today(User $u): Collection
    {
        return WorkTask::query()->visibleTo($u)->when(!self::boss($u), fn ($q) => $q->where('owner_user_id', $u->id))->with(['client', 'owner', 'lead'])
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereNotIn('status', ['done', 'cancelled'])->where('due_at', '<=', self::endOfToday()))
                ->orWhere(fn ($w) => $w->where('status', 'done')->where('completed_at', '>=', self::startOfToday()))
                ->orWhere(fn ($w) => $w->where('status', 'review'))->orWhere(fn ($w) => $w->where('status', 'blocked')))
            ->orderBy('due_at')->limit(400)->get();
    }

    public static function later(User $u): Collection
    {
        return WorkTask::query()->visibleTo($u)->when(!self::boss($u), fn ($q) => $q->where('owner_user_id', $u->id))->with(['client', 'owner', 'lead'])
            ->whereIn('status', ['todo', 'in_progress', 'paused'])->where('due_at', '>', self::endOfToday())->orderBy('due_at')->limit(100)->get();
    }

    public static function finished(User $u): Collection
    {
        return WorkTask::query()->where('owner_user_id', $u->id)->with(['client'])->where('status', 'done')->where('completed_at', '>=', now()->subDays(14))->latest('completed_at')->limit(60)->get();
    }

    public static function fresh(User $u): ?WorkTask
    {
        return WorkTask::query()->where('owner_user_id', $u->id)->whereNotNull('given_by_user_id')->where('given_by_user_id', '!=', $u->id)
            ->whereNull('seen_at')->where('status', 'todo')->with(['giver', 'client'])->latest('id')->first();
    }

    public static function late(WorkTask $t): bool { return $t->isOverdue() && $t->status !== 'review'; }

    /** [words, colour] of the small label on a task. */
    public static function label(WorkTask $t, bool $boss = false): array
    {
        return match (true) {
            $t->status === 'done' => ['Done', 'ok'], $t->status === 'cancelled' => ['Cancelled', 'plain'], $t->status === 'review' => [$boss ? 'To check' : 'Being checked', 'warn'],
            self::late($t) && $t->status === 'blocked' => ['Late, stuck', 'bad'], $t->status === 'blocked' => ['Stuck', 'bad'], self::late($t) => ['Late', 'bad'],
            $t->status === 'in_progress' => ['Started', 'blue'], $t->given_by_user_id && !$t->seen_at && $boss => ['Just given', 'ok'], default => ['To do', 'blue'],
        };
    }

    /** One card for each person with work. */
    public static function people(Collection $tasks): Collection
    {
        return $tasks->groupBy(fn ($t) => $t->owner_user_id ?? 0)->map(function ($mine) {
            $done = $mine->where('status', 'done')->count(); $late = $mine->filter(fn ($t) => self::late($t))->count();
            $stuck = $mine->where('status', 'blocked')->count(); $check = $mine->where('status', 'review')->count();
            $say = implode(', ', array_filter([$late ? "$late late" : null, $stuck ? ($stuck > 1 ? "$stuck " : '').'stuck' : null, $check ? "$check to check" : null]));
            return ['user' => $mine->first()->owner, 'open' => $mine->where('status', '!=', 'done')->values(), 'done' => $done, 'all' => $mine->count(),
                'note' => $say ?: ($done === $mine->count() ? 'All done' : null), 'tone' => $late || $stuck ? 'bad' : ($check ? 'warn' : 'ok')];
        })->sortBy(fn ($p) => [$p['open']->isEmpty(), mb_strtolower($p['user']->name ?? '~')])->values();
    }

    /** The number on Tasks: what is late for the person who gives out work, what is left today for everyone else. */
    public static function badge(User $u): int
    {
        $q = WorkTask::query()->visibleTo($u)->whereIn('status', ['todo', 'in_progress', 'paused', 'blocked']);
        return self::boss($u) ? $q->where('due_at', '<', now())->count() : $q->where('owner_user_id', $u->id)->where('due_at', '<=', self::endOfToday())->count();
    }

    public static function nav(User $u): array
    {
        $boss = self::boss($u); $ads = $u->can_('admin.google_ads');
        return array_values(array_filter([
            ['Home', route('dashboard'), 'home', request()->routeIs('dashboard')],
            ['Tasks', route('work.index'), 'list', request()->routeIs('work.*')],
            $boss ? ['Give task', route('tasks.give'), 'plus', request()->routeIs('tasks.give')] : ($ads ? ['Ads', route('admin.google_ads'), 'ads', request()->routeIs('admin.google_ads')]
                : ['My day', route('planner.index'), 'day', request()->routeIs('planner.*')]),
            ['Customers', route('clients.index'), 'shop', request()->routeIs('clients.*')],
            ['Menu', route('phone.menu'), 'menu', request()->routeIs('phone.menu')],
        ]));
    }

    /** Up to six quick buttons, first the ones that fit this person's work. */
    public static function buttons(User $u): array
    {
        $boss = self::boss($u); $ads = $u->can_('admin.google_ads');
        $b = [
            [$boss, 'Give a task', fn () => route('tasks.give'), 'plus'], [$boss, 'Who has what', fn () => route('work.index'), 'people'],
            [!$boss && $ads, 'Google Ads', fn () => route('admin.google_ads'), 'ads'], [!$boss && $ads, 'Link ad account', fn () => route('admin.google_ads').'#link-accounts', 'link'],
            [!$boss && $ads, 'Ad results', fn () => route('growth.index'), 'bars'], [!$boss && !$ads, 'My tasks', fn () => route('work.index'), 'list'],
            [true, 'Customers', fn () => route('clients.index'), 'shop'], [$boss || !$ads, 'Tickets', fn () => route('tickets.index'), 'chat'],
            [$u->can_('admin.users'), 'Staff logins', fn () => route('admin.users'), 'key'], [$boss && $ads, 'Google Ads', fn () => route('admin.google_ads'), 'ads'],
            [true, 'Add a note', fn () => route('clients.index', ['note' => 1]), 'note'], [true, 'My day', fn () => route('planner.index'), 'day'],
        ];
        return array_slice(array_map(fn ($x) => [$x[1], $x[2](), $x[3]], array_values(array_filter($b, fn ($x) => $x[0]))), 0, 6);
    }

    /** What the person who gives out work should look at. */
    public static function needs(User $u, Collection $today): Collection
    {
        return $today->filter(fn ($t) => in_array($t->status, ['review', 'blocked'], true) || self::late($t))
            ->sortBy(fn ($t) => $t->status === 'review' ? 0 : ($t->status === 'blocked' ? 1 : 2))->take(6)
            ->map(fn ($t) => ['task' => $t, 'say' => match ($t->status) { 'review' => 'Check '.self::first($t->owner).'’s work', 'blocked' => self::first($t->owner).' is stuck', default => self::first($t->owner).' is late' }])->values();
    }

    /** Every page the person can open, as the computer menu lists them. */
    public static function menu(User $u): array
    {
        $can = fn (string ...$c) => collect($c)->contains(fn ($x) => $u->can_($x));
        $waiting = Ticket::query()->visibleTo($u)->whereIn('status', ['open', 'reopened'])->count();
        $g = ['Customers' => [
            [true, 'Customers', 'clients.index', 'shop'], [$can('leads.create', 'leads.work', 'leads.view_all'), 'Leads and call backs', 'leads.index', 'person'],
            [true, 'Onboarding', 'onboarding.index', 'list'], [true, 'Renewals', 'renewals.index', 'day'],
        ], 'Work' => [
            [true, 'Tasks', 'work.index', 'list'], [true, 'Support tickets', 'tickets.index', 'chat', $waiting ? "$waiting waiting" : null], [true, 'New ticket', 'tickets.create', 'plus'], [(bool) config('crm_people.who'), 'Who is contacting us?', 'who', 'person'],
            [true, 'My day', 'planner.index', 'day'], [$can('tips.manage'), 'Daily tips', 'tips.index', 'note'], [true, 'Deliverables', 'delivery.index', 'note'],
            [true, 'Ads, SEO and social', 'growth.index', 'bars'], [$can('releases.work', 'releases.qa', 'releases.approve', 'product.backlog'), 'Releases', 'releases.index', 'list'],
            [AskAi::enabled(), 'Ask AI', 'ask-ai', 'chat'], [FreeChat::enabled(), 'CRM assistant', 'chat', 'chat'],
        ], 'Office' => [
            [$can('admin.users'), 'Staff logins and access', 'admin.users', 'key'], [$can('admin.google_ads'), 'Google Ads', 'admin.google_ads', 'ads'],
            [$can('reports.view'), 'Reports', 'reports.index', 'bars'], [$can('finance.view', 'finance.manage', 'finance.authorise'), 'Finance', 'finance.index', 'bars'],
            [true, 'People and leave', 'hr.index', 'people'], [$can('admin.integrations'), 'POS connections', 'admin.integrations', 'link'], [$can('admin.payments'), 'Card payments', 'admin.payments', 'note'],
            [$can('admin.users'), 'Feature switches', 'admin.features', 'list'], [$can('admin.users'), 'Ask AI settings', 'admin.ask-ai', 'chat'], [$can('admin.users'), 'Train Eva', 'eva-training', 'person'],
            [$can('admin.users'), 'Sound alerts', 'sounds.admin', 'bell'], [$can('admin.audit'), 'Audit log', 'admin.audit', 'note'],
        ], 'You' => [
            [!config('crm.mfa.paused'), 'Sign-in security', 'security', 'key'], [SoundAlerts::available($u), 'Sound settings', 'sounds.mine', 'bell'],
        ]];
        return array_filter(array_map(fn ($l) => array_values(array_filter($l, fn ($x) => $x[0] && Route::has($x[2]))), $g));
    }

    /** Title and back link of the dark bar for pages that have no phone version of their own. */
    public static function bar(): array
    {
        $name = request()->route()?->getName() ?? '';
        foreach (['clients' => 'Customers', 'leads' => 'Leads', 'onboarding' => 'Onboarding', 'renewals' => 'Renewals', 'tickets' => 'Support tickets', 'planner' => 'My day', 'tips' => 'Daily tips',
            'delivery' => 'Deliverables', 'growth' => 'Ads, SEO and social', 'ads' => 'Ad results', 'releases' => 'Releases', 'reports' => 'Reports', 'finance' => 'Finance', 'hr' => 'People and leave',
            'admin.users' => 'Staff logins', 'admin.staff' => 'Staff login', 'admin.google_ads' => 'Google Ads'] as $p => $t) {
            if ($name === $p || str_starts_with($name, $p.'.')) return [$t, $name === $p || str_ends_with($name, '.index') ? null : (Route::has("$p.index") ? route("$p.index") : route($p === 'admin.staff' ? 'admin.users' : 'phone.menu'))];
        }
        return [null, null];
    }

    public static function mayOpenClient(User $u, WorkTask $t): bool { return $t->client_id && Client::query()->visibleTo($u)->whereKey($t->client_id)->exists(); }
}
