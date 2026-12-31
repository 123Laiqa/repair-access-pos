<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $guarded = [];
    protected $casts = ["data" => "array"];

    public static function record(string $action, ?Model $subject = null, array $data = [], ?User $actor = null, ?string $label = null): self
    {
        $actor ??= auth()->user();
        return self::create(["action" => $action, "subject_type" => $subject ? get_class($subject) : null, "subject_id" => $subject?->getKey(), "data" => $data, "actor_user_id" => $actor?->id, "actor_label" => $label ?? $actor?->name]);
    }
}
