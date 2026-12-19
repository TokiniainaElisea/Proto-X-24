<?php
namespace App\Models\Stock;

use App\HasSyncId;
use App\Models\Stock\Product;
use Illuminate\Database\Eloquent\Model;

class Provider extends Model
{
    use HasSyncId;
    //
    protected $fillable = [
        'name_provider',
        'mail',
        'phone',
        'adress',
        'town',
        'pays',
        'name_contact',
        'note',
        'sync_id', 
        'synced_at'
    ];

    public function product()
    {
        return $this->hasMany(Product::class);
    }
}
