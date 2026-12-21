<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NutritionGoal;
use App\Support\MealTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * Daily goals the member sets. Until set, calories default to 2000 kcal and water to 2500 ml;
 * macro goals stay null (no goal).
 */
class NutritionGoalController extends Controller
{
    public function show()
    {
        return response()->json([
            'status' => true,
            'message' => 'Nutrition goals retrieved successfully',
            'data' => MealTracking::goals(Auth::user()->member_id),
        ], 200);
    }

    /**
     * Body: calories, protein_g, carbs_g, fat_g, water_ml: all optional, daily values.
     * A field left out or sent empty goes back to its default.
     */
    public function store(Request $request)
    {
        $member = Auth::user();

        $validator = Validator::make($request->all(), [
            'calories' => ['nullable', 'integer', 'min:500', 'max:10000'],
            'protein_g' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'carbs_g' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'fat_g' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'water_ml' => ['nullable', 'integer', 'min:250', 'max:10000'],
        ], [
            'calories.*' => 'Please enter a daily calorie goal between 500 and 10000 kcal.',
            'protein_g.*' => 'Please enter a daily protein goal between 0 and 1000 g.',
            'carbs_g.*' => 'Please enter a daily carbohydrate goal between 0 and 1000 g.',
            'fat_g.*' => 'Please enter a daily fat goal between 0 and 1000 g.',
            'water_ml.*' => 'Please enter a daily water goal between 250 and 10000 ml.',
        ]);
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        NutritionGoal::updateOrCreate(
            ['member_id' => $member->member_id],
            [
                'calories' => $request->input('calories'),
                'protein_g' => $request->input('protein_g'),
                'carbs_g' => $request->input('carbs_g'),
                'fat_g' => $request->input('fat_g'),
                'water_ml' => $request->input('water_ml'),
            ]
        );

        return response()->json([
            'status' => true,
            'message' => 'Nutrition goals saved successfully',
            'data' => MealTracking::goals($member->member_id),
        ], 200);
    }
}
