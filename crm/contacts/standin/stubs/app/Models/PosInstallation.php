<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosInstallation extends Model
{
    protected $guarded = [];
    protected $casts = ["shared_secret" => "encrypted", "active" => "boolean"];
}
