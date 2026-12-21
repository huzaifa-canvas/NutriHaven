<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FavoriteRecipe;
use App\Support\MealTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Hearted Spoonacular recipes (heart icon on Recipe Details).
 * A snapshot of the recipe is stored so the list shows without calling Spoonacular.
 */
class FavoriteRecipeController extends Controller
{
    /**
     * Query: per_page (default 20, max 100), page
     */
    public function index(Request $request)
    {
        $member = Auth::user();
        $perPage = min(max((int) $request->get('per_page', 20), 1), 100);

        try {
            $favorites = FavoriteRecipe::where('member_id', $member->member_id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate($perPage);

            return response()->json([
                'status' => true,
                'message' => 'Favorite recipes retrieved successfully',
                'data' => [
                    'items' => collect($favorites->items())->map(fn ($fav) => MealTracking::presentFavorite($fav)),
                    'pagination' => [
                        'total' => $favorites->total(),
                        'current_page' => $favorites->currentPage(),
                        'last_page' => $favorites->lastPage(),
                    ],
                ],
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Favorite list error', $th);
        }
    }

    /**
     * Whether a Spoonacular recipe is hearted (to fill the heart on Recipe Details).
     */
    public function check($spoonacularId)
    {
        $isFavorite = FavoriteRecipe::where('member_id', Auth::user()->member_id)
            ->where('spoonacular_id', (int) $spoonacularId)
            ->exists();

        return response()->json([
            'status' => true,
            'message' => 'Favorite status retrieved successfully',
            'data' => ['spoonacular_id' => (int) $spoonacularId, 'is_favorite' => $isFavorite],
        ], 200);
    }

    /**
     * Heart a recipe. Hearting it again refreshes the stored snapshot.
     */
    public function store(Request $request)
    {
        $member = Auth::user();

        $validator = Validator::make(
            $request->all(),
            array_merge(MealTracking::recipeRules(), ['spoonacular_id' => ['required', 'integer', 'min:1']]),
            array_merge(MealTracking::recipeMessages(), ['spoonacular_id.*' => MealTracking::MSG_GENERIC])
        );
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        try {
            $data = $validator->validated();
            $favorite = FavoriteRecipe::updateOrCreate(
                ['member_id' => $member->member_id, 'spoonacular_id' => $data['spoonacular_id']],
                MealTracking::recipeAttributes($data)
            );

            return response()->json([
                'status' => true,
                'message' => 'Added to favorites',
                'data' => MealTracking::presentFavorite($favorite),
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Favorite create error', $th);
        }
    }

    /**
     * Un-heart a recipe by its Spoonacular id. Succeeds even if it was not hearted.
     */
    public function destroy($spoonacularId)
    {
        try {
            FavoriteRecipe::where('member_id', Auth::user()->member_id)
                ->where('spoonacular_id', (int) $spoonacularId)
                ->delete();

            return response()->json([
                'status' => true,
                'message' => 'Removed from favorites',
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Favorite delete error', $th);
        }
    }

    private function serverError(string $context, \Throwable $th)
    {
        Log::error($context . ': ' . $th->getMessage(), ['file' => $th->getFile(), 'line' => $th->getLine()]);

        return response()->json(['status' => false, 'message' => MealTracking::MSG_GENERIC], 500);
    }
}
