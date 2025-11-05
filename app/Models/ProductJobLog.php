<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductJobLog extends Model
{
    protected $fillable = ['sync_log_id', 'external_id', 'status', 'reason'];
}
