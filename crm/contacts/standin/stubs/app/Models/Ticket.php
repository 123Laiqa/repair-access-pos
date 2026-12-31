<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected $guarded = [];
    public function client() { return $this->belongsTo(Client::class); }
    public function assignee() { return $this->belongsTo(User::class, "assigned_user_id"); }
    public function branch() { return $this->belongsTo(ClientBranch::class, "client_branch_id"); }
    public function reference(): string { return sprintf("T-%06d", $this->id); }
    public function scopeVisibleTo($q, User $u) { return $u->can_("clients.view_all") || $u->can_("tickets.work") ? $q : $q->where("assigned_user_id", $u->id); }
}
