<?php
namespace App\Models;

use App\HasSyncId;
use Illuminate\Database\Eloquent\Model;

class Numbering extends Model
{
    use HasSyncId;
    protected $fillable = [
        'order_prefix',
        'client_prefix',
        'product_prefix',
        'sync_id', 
        'synced_at'
    ];
}
