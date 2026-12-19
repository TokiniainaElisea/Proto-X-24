<?php
namespace App\Models\Stock;

use App\HasSyncId;
use App\Models\Stock\Product;
use Illuminate\Database\Eloquent\Model;

class Detail extends Model
{
    use HasSyncId;
    //
    protected $fillable = [
        'size',
        'color',
        'matter',
        'sync_id',
        'synced_at',
    ];

    public function product()
    {
        return $this->hasOne(Product::class);
    }}
