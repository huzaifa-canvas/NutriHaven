<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FavoriteRecipe;
use App\Models\Meal;
use App\Models\WaterLog;
use App\Support\MealTracking;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class MealController extends Controller
{
    /**
     * Options of the date filter dropdown, with their dates and display text.
     *
     * Query: today=Y-m-d (the member's local date; defaults to the server date)
     */
    public function periods(Request $request)
    {
        $validator = Validator::make($request->all(), ['today' => ['nullable', 'date_format:Y-m-d']], ['today.*' => MealTracking::MSG_GENERIC]);
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        $today = $request->filled('today') ? Carbon::createFromFormat('Y-m-d', $request->today) : Carbon::today();

        return response()->json([
            'status' => true,
            'message' => 'Date ranges retrieved successfully',
            'data' => MealTracking::periods($today),
        ], 200);
    }

    /**
     * Meal Tracking dashboard numbers for the selected date range.
     * Goals are daily goals x number of days in the range.
     *
     * Query: period (+ today), or start_date + end_date. See MealTracking::rangeValidator().
     */
    public function summary(Request $request)
    {
        $member = Auth::user();

        $validator = MealTracking::rangeValidator($request);
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        try {
            [$startDay, $endDay] = MealTracking::resolveRange($request);
            $start = $startDay->format('Y-m-d');
            $end = $endDay->format('Y-m-d');
            $days = MealTracking::rangeDays($startDay, $endDay);
            $goals = MealTracking::goals($member->member_id);

            $byType = Meal::where('member_id', $member->member_id)
                ->whereBetween('meal_date', [$start, $end])
                ->groupBy('meal_type')
                ->selectRaw('meal_type,
                    COUNT(*) as meals,
                    SUM(calories * servings) as calories,
                    SUM(COALESCE(protein_g, 0) * servings) as protein_g,
                    SUM(COALESCE(carbs_g, 0) * servings) as carbs_g,
                    SUM(COALESCE(fat_g, 0) * servings) as fat_g')
                ->get()
                ->keyBy('meal_type');

            $sum = fn ($field) => (float) $byType->sum($field);
            $goalFor = fn ($daily) => $daily === null ? null : $daily * $days;

            $calories = round($sum('calories'));
            $caloriesGoal = $goalFor($goals['calories']);

            $waterMl = (int) WaterLog::where('member_id', $member->member_id)
                ->whereBetween('log_date', [$start, $end])
                ->sum('amount_ml');
            $waterGoal = $goalFor($goals['water_ml']);

            $macro = fn ($field) => [
                'consumed_g' => MealTracking::round($sum($field)),
                'goal_g' => $goalFor($goals[$field]),
            ];

            return response()->json([
                'status' => true,
                'message' => 'Meal summary retrieved successfully',
                'data' => [
                    'period' => $request->input('period', 'custom'),
                    'start_date' => $start,
                    'end_date' => $end,
                    'range_label' => MealTracking::rangeLabel($startDay, $endDay),
                    'days' => $days,
                    'goals_set' => $goals['goals_set'],
                    'calories' => [
                        'consumed' => $calories,
                        'goal' => $caloriesGoal,
                        'left' => max($caloriesGoal - $calories, 0),
                        'over' => max($calories - $caloriesGoal, 0),
                    ],
                    'macros' => [
                        'carbs' => $macro('carbs_g'),
                        'protein' => $macro('protein_g'),
                        'fat' => $macro('fat_g'),
                    ],
                    'meal_types' => collect(MealTracking::MEAL_TYPES)->map(fn ($label, $key) => [
                        'key' => $key,
                        'label' => $label,
                        'calories' => round((float) ($byType[$key]->calories ?? 0)),
                        'meals' => (int) ($byType[$key]->meals ?? 0),
                    ])->values(),
                    'water' => [
                        'consumed_ml' => $waterMl,
                        'goal_ml' => $waterGoal,
                        'left_ml' => max($waterGoal - $waterMl, 0),
                    ],
                ],
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Meal summary error', $th);
        }
    }

    /**
     * Meals in the selected date range, newest first, paginated.
     *
     * Query: period (+ today) or start_date + end_date, meal_type (optional),
     *        per_page (default 20, max 100), page
     */
    public function index(Request $request)
    {
        $member = Auth::user();

        $validator = MealTracking::rangeValidator($request, [
            'meal_type' => ['nullable', 'in:' . implode(',', array_keys(MealTracking::MEAL_TYPES))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [
            'meal_type.*' => 'Please choose a meal type: Breakfast, Lunch, Dinner or Snack.',
            'per_page.*' => MealTracking::MSG_GENERIC,
        ]);
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        try {
            [$start, $end] = MealTracking::resolveRange($request);
            $meals = Meal::where('member_id', $member->member_id)
                ->whereBetween('meal_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
                ->when($request->filled('meal_type'), fn ($q) => $q->where('meal_type', $request->meal_type))
                ->orderByDesc('meal_date')
                ->orderByDesc('meal_time')
                ->orderByDesc('id')
                ->paginate((int) $request->get('per_page', 20));

            return response()->json([
                'status' => true,
                'message' => 'Meals retrieved successfully',
                'data' => [
                    'items' => collect($meals->items())->map(fn ($meal) => MealTracking::presentMeal($meal)),
                    'pagination' => [
                        'total' => $meals->total(),
                        'current_page' => $meals->currentPage(),
                        'last_page' => $meals->lastPage(),
                    ],
                ],
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Meal list error', $th);
        }
    }

    /**
     * Log a meal: "Add to My Meals" (Spoonacular) or "Save Meal" (manual).
     * Send multipart/form-data when uploading a photo, JSON otherwise.
     */
    public function store(Request $request)
    {
        $member = Auth::user();

        $validator = Validator::make($request->all(), MealTracking::mealRules(), MealTracking::mealMessages());
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        try {
            $data = $validator->validated();
            $attributes = $this->mealAttributes($data);

            if ($request->hasFile('photo')) {
                $attributes['image_path'] = $request->file('photo')->store('meals', 'public');
            }

            $meal = Meal::create(array_merge($attributes, ['member_id' => $member->member_id]));

            return response()->json([
                'status' => true,
                'message' => 'Meal added successfully',
                'data' => MealTracking::presentMeal($meal),
            ], 201);
        } catch (\Throwable $th) {
            return $this->serverError('Meal create error', $th);
        }
    }

    public function show($id)
    {
        $meal = $this->findMeal($id);
        if (!$meal) {
            return $this->notFound();
        }

        return response()->json([
            'status' => true,
            'message' => 'Meal retrieved successfully',
            'data' => MealTracking::presentMeal($meal),
        ], 200);
    }

    /**
     * Replace a logged meal with the values sent (same body as create).
     * Photo: send `photo` to replace it, `remove_photo=1` to remove it, or neither to keep it.
     */
    public function update(Request $request, $id)
    {
        $meal = $this->findMeal($id);
        if (!$meal) {
            return $this->notFound();
        }

        $validator = Validator::make($request->all(), MealTracking::mealRules(), MealTracking::mealMessages());
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        try {
            $data = $validator->validated();
            $attributes = $this->mealAttributes($data);
            $oldPhoto = $meal->image_path;

            if ($request->hasFile('photo')) {
                $attributes['image_path'] = $request->file('photo')->store('meals', 'public');
            } elseif ($request->boolean('remove_photo')) {
                $attributes['image_path'] = null;
            }

            $meal->update($attributes);

            if ($oldPhoto && $oldPhoto !== $meal->image_path) {
                Storage::disk('public')->delete($oldPhoto);
            }

            return response()->json([
                'status' => true,
                'message' => 'Meal updated successfully',
                'data' => MealTracking::presentMeal($meal->fresh()),
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Meal update error', $th);
        }
    }

    public function destroy($id)
    {
        $meal = $this->findMeal($id);
        if (!$meal) {
            return $this->notFound();
        }

        try {
            $photo = $meal->image_path;
            $meal->delete();

            if ($photo) {
                Storage::disk('public')->delete($photo);
            }

            return response()->json([
                'status' => true,
                'message' => 'Meal deleted successfully',
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Meal delete error', $th);
        }
    }

    /**
     * "Recent Recipes" on Add Meal: the member's most recently logged recipes, one per recipe
     * (Spoonacular by spoonacular_id, manual by name), with the latest values so the app can
     * log them again.
     *
     * Query: limit (default 10, max 20)
     */
    public function recent(Request $request)
    {
        $member = Auth::user();
        $limit = min(max((int) $request->get('limit', 10), 1), 20);

        try {
            $recent = Meal::where('member_id', $member->member_id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->unique(fn ($meal) => $meal->source === 'spoonacular' && $meal->spoonacular_id
                    ? 'spoonacular:' . $meal->spoonacular_id
                    : 'manual:' . mb_strtolower(trim($meal->name)))
                ->take($limit)
                ->values();

            $favoriteIds = FavoriteRecipe::where('member_id', $member->member_id)
                ->whereIn('spoonacular_id', $recent->pluck('spoonacular_id')->filter())
                ->pluck('spoonacular_id')
                ->all();

            return response()->json([
                'status' => true,
                'message' => 'Recent recipes retrieved successfully',
                'data' => $recent->map(function ($meal) use ($favoriteIds) {
                    $item = MealTracking::presentMeal($meal);
                    $item['last_logged_at'] = $item['created_at'];
                    $item['is_favorite'] = $meal->spoonacular_id !== null && in_array($meal->spoonacular_id, $favoriteIds, true);
                    return $item;
                }),
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Recent recipes error', $th);
        }
    }

    private function mealAttributes(array $data): array
    {
        $attributes = array_merge(MealTracking::recipeAttributes($data), [
            'source' => $data['source'],
            'spoonacular_id' => $data['source'] === 'spoonacular' ? $data['spoonacular_id'] : null,
            'meal_type' => $data['meal_type'],
            'meal_date' => $data['meal_date'],
            'meal_time' => $data['meal_time'],
            'servings' => $data['servings'],
        ]);

        return $attributes;
    }

    private function findMeal($id): ?Meal
    {
        return Meal::where('member_id', Auth::user()->member_id)->where('id', $id)->first();
    }

    private function notFound()
    {
        return response()->json([
            'status' => false,
            'message' => 'This meal could not be found. It may have been deleted.',
        ], 404);
    }

    private function serverError(string $context, \Throwable $th)
    {
        Log::error($context . ': ' . $th->getMessage(), [
            'file' => $th->getFile(),
            'line' => $th->getLine(),
        ]);

        return response()->json([
            'status' => false,
            'message' => MealTracking::MSG_GENERIC,
        ], 500);
    }
}
