<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected $fillable = ['name', 'email', 'password', 'ra_shop_id', 'ra_role', 'ra_status'];
    protected $hidden = ['password', 'remember_token'];
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }
    public function raShop() { return $this->belongsTo(RaShop::class, 'ra_shop_id'); }
    public function raBranches()
    {
        return $this->belongsToMany(RaBranch::class, 'ra_branch_user', 'user_id', 'ra_branch_id')->withTimestamps();
    }
}
