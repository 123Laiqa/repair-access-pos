<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected $fillable = ['name', 'email', 'password', 'ra_shop_id', 'ra_role', 'ra_status'];
    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes'];
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'mfa_secret' => 'encrypted', 'mfa_enabled_at' => 'datetime', 'mfa_recovery_codes' => 'array'];
    }

    /** Admin roles must use an authenticator app (Business email & migration addendum). Support identities use CRM MFA. */
    public function mfaRequired(): bool
    {
        if (\App\Services\RaCustomerHandover::row($this)) return true;
        return (bool) config('ra_identity.mfa_enforce', true) && (in_array($this->ra_role, config('ra_identity.mfa_roles', ['super_admin', 'owner', 'manager']), true) || \App\Services\Staff\RaAccountTools::twoStepRole($this))
            && !$this->ra_support_grant_id;
    }

    public function hasMfa(): bool { return $this->mfa_enabled_at !== null && !empty($this->mfa_secret); }
    public function raShop() { return $this->belongsTo(RaShop::class, 'ra_shop_id'); }
    public function raBranches()
    {
        return $this->belongsToMany(RaBranch::class, 'ra_branch_user', 'user_id', 'ra_branch_id')->withTimestamps();
    }
}
