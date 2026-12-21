<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaterLog extends Model
{
    protected $table = 'water_logs';

    protected $fillable = ['member_id', 'log_date', 'amount_ml'];

    protected $casts = [
        'log_date' => 'date:Y-m-d',
        'amount_ml' => 'integer',
    ];

    public function member()
    {
        return $this->belongsTo(Members::class, 'member_id', 'member_id');
    }
}
