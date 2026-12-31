<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    protected $fillable = ['legal_name', 'trading_name', 'status', 'account_owner_id', 'timezone', 'notes'];

    public function displayName(): string { return $this->trading_name ?: $this->legal_name; }
    public function owner() { return $this->belongsTo(User::class, 'account_owner_id'); }
    public function staff() { return $this->belongsToMany(User::class)->withPivot('responsibility'); }
    public function branches() { return $this->hasMany(ClientBranch::class); }
    public function contacts() { return $this->hasMany(Contact::class); }
    public function services() { return $this->hasMany(ClientService::class); }
    public function activities() { return $this->hasMany(Activity::class); }
    public function tickets() { return $this->hasMany(Ticket::class); }
    public function posMappings() { return $this->hasMany(PosMapping::class); }

    public function scopeVisibleTo($q, User $user)
    {
        if ($user->can_('clients.view_all')) return $q;
        if ($user->can_('clients.open_all')) return $q;
        return $q->where(fn ($w) => $w->where('account_owner_id', $user->id)->orWhereHas('staff', fn ($s) => $s->where('users.id', $user->id)));
    }
}
