<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One login at one POS shop: who, and what they may open. Never a password, code or authenticator detail. */
class PosLogin extends Model
{
    public const LEVELS = ['owner' => 'Owner', 'manager' => 'Manager', 'staff' => 'Staff'];
    /** What each level is called on a contact. */
    public const ROLES = ['owner' => 'owner', 'manager' => 'manager', 'staff' => 'employee'];

    protected $fillable = ['pos_login_shop_id', 'pos_user_id', 'name', 'email', 'level', 'active', 'all_branches', 'branches', 'contact_id', 'settled', 'made', 'filled', 'removed_at'];
    protected $casts = ['active' => 'boolean', 'all_branches' => 'boolean', 'branches' => 'array', 'settled' => 'boolean', 'made' => 'boolean', 'filled' => 'array', 'removed_at' => 'datetime', 'pos_user_id' => 'integer'];
    protected $attributes = ['settled' => false, 'made' => false];

    public function shop() { return $this->belongsTo(PosLoginShop::class, 'pos_login_shop_id'); }
    public function works(): bool { return $this->active && !$this->removed_at; }
    public function role(): string { return self::ROLES[$this->level]; }
    public function where_(): string { return $this->all_branches ? 'all branches' : (implode(', ', $this->branches ?? []) ?: 'no branch chosen'); }
}
