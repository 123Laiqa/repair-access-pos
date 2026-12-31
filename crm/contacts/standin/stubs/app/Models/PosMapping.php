<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosMapping extends Model
{
    protected $fillable = ["client_id", "pos_installation_id", "pos_shop_id", "portal_enabled"];
    public function installation() { return $this->belongsTo(PosInstallation::class, "pos_installation_id"); }
    public function branchMappings() { return $this->hasMany(PosBranchMapping::class); }
    public function client() { return $this->belongsTo(Client::class); }
}
