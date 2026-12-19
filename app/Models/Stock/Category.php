<?php

namespace App\Models\Stock;

use App\HasSyncId;
use App\Models\Stock\Product;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasSyncId;
    //
    protected $fillable = [
        'name_category',
        'sync_id', 
        'synced_at'
    ];

    public function product(){
        return $this->hasMany(Product::class, 'category_id');
    }
}
