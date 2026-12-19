<?php

namespace App\Models;

use App\HasSyncId;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use HasSyncId;
    protected $fillable = [
        'label',
        'amount',
        'type',
        'note',
        'sync_id', 
        'synced_at'
    ];
}
