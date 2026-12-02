<?php
namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Permanent opaque external identifiers, not customer names, IMEIs or database IDs. */
class RaRepairSlug
{
    public static function key($repairId): string
    {
        $row = DB::table('ra_repairs')->where('id', (int) $repairId)->first(['id','slug','device_model']);
        if (!$row) { return (string) $repairId; }
        if ($row->slug) { return (string) $row->slug; }
        // Repairs inserted by existing legacy controllers are lazily assigned on first link rendering.
        for ($n=0; $n<10; $n++) {
            $prefix = Str::slug((string) ($row->device_model ?: 'device'));
            $prefix = substr($prefix ?: 'device', 0, 65);
            $slug = $prefix.'-repair-'.substr(bin2hex(random_bytes(5)), 0, 8);
            try {
                $affected = DB::table('ra_repairs')->where('id',$row->id)->whereNull('slug')->update(['slug'=>$slug]);
                if ($affected) { return $slug; }
                $saved = DB::table('ra_repairs')->where('id',$row->id)->value('slug');
                if ($saved) { return (string) $saved; }
            } catch (\Illuminate\Database\QueryException $e) {
                // Unique index collision only, do not swallow other SQL errors.
                if (!in_array((string) $e->getCode(), ['23000'], true)) { throw $e; }
            }
        }
        throw new \RuntimeException('Unable to assign unique repair URL');
    }
}
