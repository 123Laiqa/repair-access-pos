<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AgentPro\{EvaExam, EvaPhones, EvaVoice};
use Illuminate\Console\Command;

/** Eva's test for the phone trader menu, on the real voice model. Turns nothing on and changes no record. */
class RaEvaExam extends Command
{
    protected $signature = 'ra:eva-exam {user : The owner or manager to test her as, by number. Use a test shop with the phone trader menu} {--changes : Mark her as if she may save stock and prices} {--only= : One request, by number}';
    protected $description = 'Asks Eva the phone trader requests and counts how many she gets right. Nothing is saved.';

    public function handle(): int
    {
        $u = User::find((int) $this->argument('user'));
        if (!$u || !$u->ra_shop_id) { $this->error('No such person.'); return self::FAILURE; }
        // For this run only, in this program's own memory.
        config(['ra_phone_layout.eva' => (string) $u->ra_shop_id, 'ra_phone_layout.eva_changes' => $this->option('changes') ? (string) $u->ra_shop_id : '0']);
        if (!EvaPhones::knows($u)) { $this->error('That person is not an owner or manager of a shop with the phone trader menu.'); return self::FAILURE; }
        if (!EvaVoice::hasKey()) { $this->error('There is no Gemini key on this server.'); return self::FAILURE; }
        $right = $n = $lost = 0; $exam = app(EvaExam::class);
        $pages = EvaVoice::pages($u);
        foreach (EvaExam::requests(EvaPhones::grid($u)) as $i => $q) {
            if (isset($q['needs']) && !isset($pages[$q['needs']])) continue;
            if ($this->option('only') && (int) $this->option('only') !== $i + 1) continue;
            $n++;
            try {
                $x = $exam->one($u, $q);
            } catch (\Throwable $e) {
                $lost++; $this->line(sprintf('%2d  NO ANSWER  %s', $i + 1, $q['say'])); $this->line('      '.($e instanceof \RuntimeException ? $e->getMessage() : 'It could not be asked.'));
                if ($lost > 3) { $this->error('Stopped: Google is not answering.'); return self::FAILURE; }
                continue;
            }
            $right += (int) $x['pass'];
            $this->line(sprintf('%2d  %s  %s', $i + 1, $x['pass'] ? 'RIGHT' : 'WRONG', $q['say']));
            if (!$x['pass']) { $this->line('      '.$x['why']); $this->line('      She did: '.mb_substr($x['did'], 0, 300)); }
        }
        $this->info("$right of $n right".($lost ? ", $lost not answered" : '').'.');
        return $right === $n ? self::SUCCESS : self::FAILURE;
    }
}
