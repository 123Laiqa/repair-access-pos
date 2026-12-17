<?php

namespace App\Console\Commands;

use App\Services\RaHelpGuides;
use Illuminate\Console\Command;

/** Writes the approved customer guides to a Markdown file to ship with a release. Handover notes are left out. */
class ExportRaHelpGuides extends Command
{
    protected $signature = 'ra:help-guides-export {path : file to write} {--release= : only guides approved for this release}';

    protected $description = 'Write approved help guides to a Markdown file for a release';

    public function handle(): int
    {
        if (!RaHelpGuides::available()) {
            $this->error('Help guides are switched off.');
            return self::FAILURE;
        }
        file_put_contents($this->argument('path'), RaHelpGuides::releaseMarkdown($this->option('release') ?: null));
        $this->info('Written to '.$this->argument('path'));

        return self::SUCCESS;
    }
}
