<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    protected $fillable = ['client_id', 'client_branch_id', 'name', 'job_title', 'email', 'phone', 'preferred_channel', 'marketing_consent', 'suppressed'];
    protected $casts = ['marketing_consent' => 'boolean', 'suppressed' => 'boolean'];

    public function client() { return $this->belongsTo(Client::class); }
    public function branch() { return $this->belongsTo(ClientBranch::class, 'client_branch_id'); }
}
