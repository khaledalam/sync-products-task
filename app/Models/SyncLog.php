<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncLog extends Model
{
    protected $fillable = [
        'source', 'fetched', 'created', 'updated', 'skipped', 'failed', 'batch_id', 'status', 'notes'
    ];
}
