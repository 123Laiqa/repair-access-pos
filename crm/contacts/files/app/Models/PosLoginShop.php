<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A shop in the POS, as the POS last told us. */
class PosLoginShop extends Model
{
    protected $fillable = ['pos_installation_id', 'pos_shop_id', 'name', 'status', 'sent_at'];
    protected $casts = ['sent_at' => 'integer', 'pos_shop_id' => 'integer'];

    public function logins() { return $this->hasMany(PosLogin::class); }

    /** The customer this shop is linked to, if someone has linked it. */
    public function client(): ?Client
    {
        $id = PosMapping::where('pos_installation_id', $this->pos_installation_id)->where('pos_shop_id', $this->pos_shop_id)->value('client_id');
        return $id ? Client::find($id) : null;
    }
}
