<?php

namespace App\Models;

use App\HasSyncId;
use App\Models\Client;
use App\Models\Devis_details;
use Illuminate\Database\Eloquent\Model;

class Devis extends Model
{
    use HasSyncId;
    protected $fillable = [
        'client_id',
        'status',
        'total_price',
        'note',
        'payment_method',
        'quote_reference',
        'sync_id', 
        'synced_at'
    ];

    public function devis_details(){
        return $this->hasMany(Devis_details::class);
    }

    public function client(){
        return $this->belongsTo(Client::class);
    }
}
