<?php

namespace App\Models;

use App\HasSyncId;
use App\Models\Sales;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use HasSyncId;
    use HasFactory;
   
    protected $fillable = [
        'title',
        'name',
        'firstname',
        'phone',
        'adress',
        'town',
        'client_number',
        'client_type',
        'sync_id', 
        'synced_at'
    ];

    public function sales(){
        return $this->hasMany(Sales::class);
    }
}
