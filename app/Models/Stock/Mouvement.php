<?php

namespace App\Models\Stock;

use App\HasSyncId;
use App\Models\Stock\Product;
use Illuminate\Database\Eloquent\Model;

class Mouvement extends Model
{
    use HasSyncId;
    //
    protected $fillable = [
        'enter_date',
        'initial_quantity',
        'in_stock',
        'provider_price',
        'product_id',
        'sync_id', 
        'synced_at'
    ];

    public function product(){
        return $this->belongsTo(Product::class);
    }
}
