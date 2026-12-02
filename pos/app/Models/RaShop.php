<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class RaShop extends Model {
 protected $table='ra_shops';
 protected $fillable=['name','slug','contact_email','phone','status','review_note','reviewed_by','reviewed_at','business_mode'];
 protected $casts=['reviewed_at'=>'datetime'];
 public function branches(){return $this->hasMany(RaBranch::class,'ra_shop_id');}
 public function staff(){return $this->hasMany(User::class,'ra_shop_id');}
}