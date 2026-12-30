<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtherEmail extends Model
{
    protected $fillable = ['owner_type', 'owner_key', 'email'];
}
