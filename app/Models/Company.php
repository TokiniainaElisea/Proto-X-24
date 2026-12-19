<?php
namespace App\Models;

use App\HasSyncId;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasSyncId;
    protected $fillable = [
        'name',
        'legal_name',
        'address',
        'phone',
        'nif',
        'stat',
        'rcs',
        'sync_id', 
        'synced_at'
    ];
}
