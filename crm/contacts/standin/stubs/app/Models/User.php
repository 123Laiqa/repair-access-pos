<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $guarded = [];
    protected $casts = ['password' => 'hashed'];
    public function roleRows() { return $this->hasMany(RoleAssignment::class); }
    public function roles(): array { return $this->roleRows->pluck('role')->all(); }
    public function capabilities(): array { return collect($this->roles())->flatMap(fn ($r) => config('crm.roles')[$r][2] ?? [])->unique()->values()->all(); }
    public function can_(string $c): bool { return in_array($c, $this->capabilities(), true); }
}
