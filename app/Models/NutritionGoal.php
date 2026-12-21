<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NutritionGoal extends Model
{
    protected $table = 'member_nutrition_goals';

    protected $fillable = ['member_id', 'calories', 'protein_g', 'carbs_g', 'fat_g', 'water_ml'];

    protected $casts = [
        'calories' => 'integer',
        'protein_g' => 'integer',
        'carbs_g' => 'integer',
        'fat_g' => 'integer',
        'water_ml' => 'integer',
    ];

    public function member()
    {
        return $this->belongsTo(Members::class, 'member_id', 'member_id');
    }
}
