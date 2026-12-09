<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RaBranch extends Model
{
    use SoftDeletes;

    protected $table = 'ra_branches';
    protected $fillable = [
        'ra_shop_id', 'name', 'address', 'city', 'postcode', 'phone',
        'email', 'opening_hours', 'is_active', 'address_line2', 'mobile', 'landline', 'latitude', 'longitude',
        'about_html', 'map_embed_src', 'map_profile_url', 'image_path', 'hours_structured', 'slot_minutes', 'slot_capacity'
    ];
    protected $casts = ['is_active' => 'boolean'];
    public function shop() { return $this->belongsTo(RaShop::class, 'ra_shop_id'); }
    public static function availableTo(User $user): \Illuminate\Database\Eloquent\Builder
    {
        $shop = (int) $user->ra_shop_id;
        $branches = static::query()->where('ra_shop_id', $shop)->where('is_active', true);
        if ($user->ra_role !== 'owner') {
            $branches->whereHas('employees', fn($staff) => $staff->where('users.id', $user->id)
                ->where('ra_branch_user.ra_shop_id', $shop));
        }
        return $branches;
    }

    public function employees()
    {
        return $this->belongsToMany(User::class, 'ra_branch_user', 'ra_branch_id', 'user_id')->withTimestamps();
    }
}
