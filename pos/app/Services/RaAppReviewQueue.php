<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Read model for the local Eva developer queue. One ticket per submitted revision.
 * A future CRM adapter can upsert this envelope after authorisation. No network writes.
 */
final class RaAppReviewQueue
{
    public static function ticket(RaAppBuilder $builder, string $kind, int $id): array
    {
        abort_unless($builder->actor->ra_role === 'manager', 403);
        $row = $builder->current($kind, $id);
        abort_if($row->status === 'draft', 403);
        $events = DB::table('ra_app_events')->where('revision', $id)->orderBy('id')->get();
        $submitted = $events->firstWhere('status', 'submitted');
        abort_unless($submitted, 409);

        return $builder->scope() + [
            'schema' => 'mobile-review.v1',
            'key' => "app-{$builder->shop}-{$builder->branch}-$kind-$id",
            'kind' => $kind, 'revision' => $id, 'status' => $row->status,
            'submitted_by' => $submitted->actor, 'submitted_at' => $submitted->created_at,
            'requirements' => json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR),
            'events' => $events->all(),
        ];
    }
}
