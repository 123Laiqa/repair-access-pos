<?php
// Saves new lessons for Eva from a private file (a list of texts), on trial only: practice calls hear them, no shop does.
// Never touches lessons already there; the same text is never saved twice; stops if an older lesson would drop out of practice calls.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AgentPro\EvaLessons;
use Illuminate\Support\Facades\DB;
$want = json_decode((string) @file_get_contents($argv[2]), true);
if (!is_array($want) || !$want) exit("STOPPED: no lessons file.\n");
$rows = fn () => DB::table('ra_eva_lessons')->orderBy('id')->get(['id', 'text', 'status']);
$count = fn ($all) => $all->whereIn('status', ['live', 'trying'])->sum(fn ($l) => mb_strlen($l->text));
try {
    DB::transaction(function () use ($want, $rows, $count) {
        $old = $rows();
        echo 'before: '.$old->count().' lessons, '.$count($old)." letters in practice calls\n";
        foreach ($want as $i => $t) {
            $t = EvaLessons::clean($t);
            $there = $old->firstWhere('text', $t);
            $id = $there->id ?? EvaLessons::add($t, 'pasted', 'Owner');
            $l = DB::table('ra_eva_lessons')->where('id', $id)->first();
            echo 'lesson '.($i + 1).": id $id | {$l->status} | ".mb_strlen($l->text).' letters | word for word '.($l->text === $t && $t === $want[$i] ? 'yes' : 'NO').($there ? ' | was there already' : ' | saved')."\n";
        }
        $now = $rows();
        if ($now->whereIn('id', $old->pluck('id'))->values()->toJson() !== $old->values()->toJson()) throw new RuntimeException('an older lesson changed');
        if ($count($now) > EvaLessons::LIVE_MOST) throw new RuntimeException('too long for one practice call: '.$count($now).' letters');
        echo 'after: '.$now->count().' lessons, '.$count($now).' of '.EvaLessons::LIVE_MOST." letters in practice calls. Older lessons unchanged.\n";
    });
} catch (Throwable $e) { exit('STOPPED, nothing saved: '.$e->getMessage()."\n"); }
$marks = fn (bool $training) => collect($want)->filter(fn ($t) => str_contains(EvaLessons::guide($training), str_replace("\n", "\n  ", $t)))->count();
echo 'practice calls carry '.$marks(true).' of '.count($want).'; shops carry '.$marks(false)."\n";
