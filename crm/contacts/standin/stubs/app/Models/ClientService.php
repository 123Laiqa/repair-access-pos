<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientService extends Model
{
    protected $guarded = [];
    public function branch() { return $this->belongsTo(ClientBranch::class, "client_branch_id"); }
}
