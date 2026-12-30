<?php

namespace App\Http\Controllers;

use App\Services\RaHelpGuides;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RaHelpGuidesController extends Controller
{
    private function editor(Request $r): int
    {
        abort_unless(RaHelpGuides::available(), 404);
        abort_unless(RaHelpGuides::canEdit($r->user()), 403);

        return (int) $r->user()->id;
    }

    private function reader(Request $r): void
    {
        abort_unless(RaHelpGuides::available(), 404);
        abort_unless(RaHelpGuides::canRead($r->user()), 403);
    }

    // Shop staff: approved customer guides only.

    public function index(Request $r)
    {
        $this->reader($r);
        $q = mb_substr((string) $r->query('q', ''), 0, 100);

        // Phone traders also have the guides for their own pages.
        $own = \App\Services\Phones\PhoneTrade::for($r->user()) ? array_filter((array) config('ra_phone_help'), fn ($g) => collect(preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY))->every(fn ($w) => str_contains(mb_strtolower($g[0].' '.$g[1]), $w))) : [];

        return view('ra.help.index', ['own' => $own, 'articles' => RaHelpGuides::search($q, false), 'q' => $q]);
    }

    public function show(Request $r, string $slug)
    {
        $this->reader($r);
        if (str_starts_with($slug, 'phones-') && \App\Services\Phones\PhoneTrade::for($r->user()) && ($g = config('ra_phone_help')[substr($slug, 7)] ?? null))
            return view('ra.help.phones', ['g' => $g]);
        $a = RaHelpGuides::bySlug($slug);
        abort_unless($a && $a->status === 'approved' && $a->approved_version, 404);

        return view('ra.help.show', ['a' => $a, 'v' => RaHelpGuides::version((int) $a->id, (int) $a->approved_version)]);
    }

    // Super Admin: every article, drafts and handover notes included.

    public function admin(Request $r)
    {
        $actor = $this->editor($r);
        RaHelpGuides::ensureStarter($actor);
        $q = mb_substr((string) $r->query('q', ''), 0, 100);

        return view('ra.help.admin', ['articles' => RaHelpGuides::search($q, true), 'q' => $q,
            'missing' => RaHelpGuides::missing(), 'topics' => RaHelpGuides::topics()]);
    }

    public function edit(Request $r, int $id)
    {
        $this->editor($r);
        $a = RaHelpGuides::article($id);
        abort_unless($a, 404);
        $version = (int) $r->query('version', $a->current_version);

        return view('ra.help.edit', ['a' => $a, 'v' => RaHelpGuides::version($id, $version) ?? abort(404),
            'viewing' => $version, 'history' => RaHelpGuides::history($id), 'topics' => RaHelpGuides::topics()]);
    }

    private function fields(Request $r): array
    {
        return $r->validate([
            'title' => 'required|string|max:160',
            'feature_key' => ['nullable', Rule::in(array_keys(RaHelpGuides::topics()))],
            'customer_body' => 'required|string|max:20000',
            'frontend_notes' => 'nullable|string|max:20000',
            'backend_notes' => 'nullable|string|max:20000',
            'change_note' => 'nullable|string|max:255',
        ]) + ['delivery_verified' => !$r->boolean('delivery_unverified')];
    }

    public function store(Request $r)
    {
        $actor = $this->editor($r);
        $d = $this->fields($r);
        $id = RaHelpGuides::save(null, $d, $actor);

        return redirect()->route('ra.help.admin.edit', $id)->with('message', 'Guide saved as a draft.');
    }

    public function update(Request $r, int $id)
    {
        $actor = $this->editor($r);
        $d = $this->fields($r);
        RaHelpGuides::save($id, $d, $actor);

        return redirect()->route('ra.help.admin.edit', $id)->with('message', 'Saved as a new version. Approve it to show it to shops.');
    }

    public function approve(Request $r, int $id)
    {
        $actor = $this->editor($r);
        $d = $r->validate(['release_tag' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 ._\-]+$/']]);
        RaHelpGuides::approve($id, $actor, $d['release_tag'] ?? null);

        return redirect()->route('ra.help.admin.edit', $id)->with('message', 'Approved. Shop staff now see this version.');
    }

    public function restore(Request $r, int $id, int $version)
    {
        $actor = $this->editor($r);
        RaHelpGuides::restore($id, $version, $actor);

        return redirect()->route('ra.help.admin.edit', $id)->with('message', 'Version '.$version.' restored as a new draft.');
    }
}
