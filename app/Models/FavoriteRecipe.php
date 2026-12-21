<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FavoriteRecipe extends Model
{
    protected $table = 'favorite_recipes';

    protected $fillable = [
        'member_id', 'spoonacular_id', 'name', 'description', 'serving_label', 'calories', 'protein_g', 'carbs_g',
        'fat_g', 'micronutrients', 'ingredients', 'diet_tags', 'allergens', 'image_url', 'ready_in_minutes', 'difficulty',
    ];

    protected $casts = [
        'spoonacular_id' => 'integer',
        'calories' => 'float',
        'protein_g' => 'float',
        'carbs_g' => 'float',
        'fat_g' => 'float',
        'micronutrients' => 'array',
        'ingredients' => 'array',
        'diet_tags' => 'array',
        'allergens' => 'array',
        'ready_in_minutes' => 'integer',
    ];

    public function member()
    {
        return $this->belongsTo(Members::class, 'member_id', 'member_id');
    }
}
