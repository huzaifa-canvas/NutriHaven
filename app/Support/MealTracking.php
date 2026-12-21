<?php

namespace App\Support;

use App\Models\FavoriteRecipe;
use App\Models\Meal;
use App\Models\NutritionGoal;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Shared rules and output for meal tracking (Meal Tracking, Add Meal, Recipe Details,
 * Log Meal Manually, Nutrition Details screens).
 *
 * Spoonacular and manual meals are treated the same: same table, same fields, same
 * validation. `source` only records where the data came from. The app talks to
 * Spoonacular itself and sends us the recipe data; the server never calls Spoonacular.
 *
 * Validation messages are written for members and shown as-is in the app.
 */
class MealTracking
{
    public const MEAL_TYPES = [
        'breakfast' => 'Breakfast',
        'lunch' => 'Lunch',
        'dinner' => 'Dinner',
        'snack' => 'Snack',
    ];

    public const SOURCES = ['manual', 'spoonacular'];

    // Used when the member has not set a goal.
    public const DEFAULT_CALORIES = 2000;
    public const DEFAULT_WATER_ML = 2500;

    // Date filter dropdown options, in display order. See periodRange().
    public const PERIODS = [
        'today' => 'Today',
        'this_week' => 'This Week',
        'this_month' => 'This Month',
        'last_3_months' => 'Last 3 Months',
        'last_6_months' => 'Last 6 Months',
        'last_12_months' => 'Last 12 Months',
        'custom' => 'Custom Range',
    ];

    // Longest date range accepted by the summary/list endpoints ("Last 12 Months" fits).
    public const MAX_RANGE_DAYS = 366;

    public const MSG_GENERIC = 'Something went wrong. Please try again.';

    /**
     * Rules for the recipe part shared by meals and favorites.
     */
    public static function recipeRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'serving_label' => ['nullable', 'string', 'max:100'],
            'calories' => ['required', 'numeric', 'min:0', 'max:100000'],
            'protein_g' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'carbs_g' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'fat_g' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'micronutrients' => ['nullable', 'array', 'max:100'],
            'micronutrients.*.name' => ['required', 'string', 'max:100'],
            'micronutrients.*.amount' => ['nullable', 'numeric', 'min:0'],
            'micronutrients.*.unit' => ['nullable', 'string', 'max:20'],
            'ingredients' => ['nullable', 'array', 'max:100'],
            'ingredients.*.name' => ['required', 'string', 'max:255'],
            'ingredients.*.amount' => ['nullable', 'numeric', 'min:0'],
            'ingredients.*.unit' => ['nullable', 'string', 'max:50'],
            'diet_tags' => ['nullable', 'array', 'max:30'],
            'diet_tags.*' => ['string', 'max:50', 'distinct'],
            'allergens' => ['nullable', 'array', 'max:30'],
            'allergens.*' => ['string', 'max:50', 'distinct'],
            'image_url' => ['nullable', 'url', 'max:1000'],
            'ready_in_minutes' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'difficulty' => ['nullable', 'string', 'max:50'],
        ];
    }

    public static function recipeMessages(): array
    {
        return [
            'name.required' => 'Please enter a meal name.',
            'name.max' => 'The meal name is a bit long. Please keep it under 255 characters.',
            'description.max' => 'The description is a bit long. Please keep it under 2000 characters.',
            'calories.required' => 'Please enter the calories.',
            'calories.numeric' => 'Calories must be a number.',
            'calories.min' => 'Calories cannot be negative.',
            'calories.max' => 'Please check the calories, that number looks too high.',
            'protein_g.*' => 'Protein must be a number of 0 or more.',
            'carbs_g.*' => 'Carbohydrates must be a number of 0 or more.',
            'fat_g.*' => 'Fat must be a number of 0 or more.',
            'micronutrients.*.name.required' => 'Please enter a name for each nutrient.',
            'micronutrients.*.amount.*' => 'Nutrient amounts must be a number of 0 or more.',
            'ingredients.*.name.required' => 'Please enter a name for each ingredient.',
            'ingredients.*.amount.*' => 'Ingredient amounts must be a number of 0 or more.',
            'ingredients.max' => 'You can add up to 100 ingredients.',
            'diet_tags.*.distinct' => 'You added the same dietary tag twice. Please remove the duplicate.',
            'diet_tags.*.max' => 'Dietary tags must be under 50 characters.',
            'allergens.*.distinct' => 'You added the same allergen twice. Please remove the duplicate.',
            'allergens.*.max' => 'Allergens must be under 50 characters.',
            'image_url.*' => self::MSG_GENERIC,
            'ready_in_minutes.*' => self::MSG_GENERIC,
        ];
    }

    /**
     * Rules for logging (or updating) a meal: recipe fields + when, what type, how much.
     */
    public static function mealRules(): array
    {
        return array_merge(self::recipeRules(), [
            'source' => ['required', 'in:' . implode(',', self::SOURCES)],
            'spoonacular_id' => ['nullable', 'required_if:source,spoonacular', 'integer', 'min:1'],
            'meal_type' => ['required', 'in:' . implode(',', array_keys(self::MEAL_TYPES))],
            'meal_date' => ['required', 'date_format:Y-m-d'],
            'meal_time' => ['required', 'date_format:H:i'],
            'servings' => ['required', 'numeric', 'min:0.01', 'max:100'],
            // Manual meals need at least one ingredient (Ingredients * on Log Meal Manually).
            'ingredients' => ['nullable', 'required_if:source,manual', 'array', 'max:100'],
            'photo' => ['nullable', 'image', 'max:5120'],
            'remove_photo' => ['nullable', 'boolean'],
        ]);
    }

    public static function mealMessages(): array
    {
        return array_merge(self::recipeMessages(), [
            'source.*' => self::MSG_GENERIC,
            'spoonacular_id.*' => self::MSG_GENERIC,
            'meal_type.*' => 'Please choose a meal type: Breakfast, Lunch, Dinner or Snack.',
            'meal_date.*' => 'Please choose the date of the meal.',
            'meal_time.*' => 'Please choose the time of the meal.',
            'servings.*' => 'Please enter a serving size greater than 0.',
            'ingredients.required_if' => 'Please add at least one ingredient.',
            'photo.*' => 'The photo must be an image of 5 MB or less.',
            'remove_photo.*' => self::MSG_GENERIC,
        ]);
    }

    /**
     * Date range for a period of the date filter dropdown, counted from `$today`
     * (the member's local date). Weeks run Monday to Sunday; month periods end on
     * the last day of the current month (e.g. Last 3 Months on Aug 14 = Jun 1 - Aug 31).
     *
     * @return array{0: Carbon, 1: Carbon} [start, end]
     */
    public static function periodRange(string $period, Carbon $today): array
    {
        $today = $today->copy()->startOfDay();
        $monthsBack = ['this_month' => 0, 'last_3_months' => 2, 'last_6_months' => 5, 'last_12_months' => 11];

        return match ($period) {
            'today' => [$today->copy(), $today->copy()],
            'this_week' => [$today->copy()->startOfWeek(Carbon::MONDAY), $today->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay()],
            default => [
                $today->copy()->startOfMonth()->subMonthsNoOverflow($monthsBack[$period]),
                $today->copy()->endOfMonth()->startOfDay(),
            ],
        };
    }

    /**
     * Options of the date filter dropdown with their ranges and display text.
     */
    public static function periods(Carbon $today): array
    {
        $out = [];
        foreach (self::PERIODS as $key => $label) {
            if ($key === 'custom') {
                $out[] = ['key' => $key, 'label' => $label, 'start_date' => null, 'end_date' => null, 'range_label' => null];
                continue;
            }
            [$start, $end] = self::periodRange($key, $today);
            $out[] = [
                'key' => $key,
                'label' => $label,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'range_label' => self::rangeLabel($start, $end),
            ];
        }
        return $out;
    }

    /**
     * "Aug 14, 2024", "Aug 12 – Aug 18, 2024" or "Sep 1, 2023 – Aug 31, 2024".
     */
    public static function rangeLabel(Carbon $start, Carbon $end): string
    {
        if ($start->isSameDay($end)) {
            return $start->format('M j, Y');
        }
        if ($start->year === $end->year) {
            return $start->format('M j') . ' – ' . $end->format('M j, Y');
        }
        return $start->format('M j, Y') . ' – ' . $end->format('M j, Y');
    }

    /**
     * Validator for the date filter: either `period` (+ optional `today`) or
     * `start_date` + `end_date` (also used with period=custom).
     */
    public static function rangeValidator(Request $request, array $extraRules = [], array $extraMessages = []): ValidatorContract
    {
        $validator = Validator::make($request->all(), array_merge([
            'period' => ['nullable', 'in:' . implode(',', array_keys(self::PERIODS))],
            'today' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'required_without:period', 'required_if:period,custom', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_without:period', 'required_if:period,custom', 'date_format:Y-m-d'],
        ], $extraRules), array_merge([
            'period.*' => 'Please choose a date range.',
            'today.*' => self::MSG_GENERIC,
            'start_date.*' => 'Please choose a start date.',
            'end_date.*' => 'Please choose an end date.',
        ], $extraMessages));

        $validator->after(function ($validator) use ($request) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            [$start, $end] = self::resolveRange($request);
            if ($end->lt($start)) {
                $validator->errors()->add('end_date', 'The end date must be on or after the start date.');
            } elseif ($start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('end_date', 'Please choose a range of up to 12 months.');
            }
        });

        return $validator;
    }

    /**
     * The range asked for, after rangeValidator passed.
     *
     * @return array{0: Carbon, 1: Carbon} [start, end]
     */
    public static function resolveRange(Request $request): array
    {
        $period = $request->input('period');
        if ($period && $period !== 'custom') {
            $today = $request->filled('today') ? Carbon::createFromFormat('Y-m-d', $request->input('today')) : Carbon::today();
            return self::periodRange($period, $today);
        }

        return [
            Carbon::createFromFormat('Y-m-d', $request->input('start_date'))->startOfDay(),
            Carbon::createFromFormat('Y-m-d', $request->input('end_date'))->startOfDay(),
        ];
    }

    /**
     * Number of days in a range, both ends included.
     */
    public static function rangeDays(Carbon $start, Carbon $end): int
    {
        return (int) $start->diffInDays($end) + 1;
    }

    /**
     * 422 response: first problem as `message` (ready for a toast), every field in `errors`.
     */
    public static function invalid(\Illuminate\Contracts\Validation\Validator $validator): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'status' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422);
    }

    /**
     * Validated recipe values ready to save (keys present in recipeRules only).
     */
    public static function recipeAttributes(array $data): array
    {
        $out = [];
        foreach (array_keys(self::recipeRules()) as $key) {
            if (!str_contains($key, '.')) {
                $out[$key] = $data[$key] ?? null;
            }
        }

        $out['diet_tags'] = array_values($out['diet_tags'] ?? []);
        $out['allergens'] = array_values($out['allergens'] ?? []);
        $out['ingredients'] = self::cleanList($out['ingredients'] ?? [], ['name', 'amount', 'unit']);
        $out['micronutrients'] = self::cleanList($out['micronutrients'] ?? [], ['name', 'amount', 'unit']);

        return $out;
    }

    /**
     * Keep only known keys of each item and cast amounts to numbers.
     */
    private static function cleanList(array $items, array $keys): array
    {
        return array_values(array_map(function ($item) use ($keys) {
            $clean = [];
            foreach ($keys as $key) {
                $value = $item[$key] ?? null;
                $clean[$key] = ($key === 'amount' && $value !== null && $value !== '') ? (float) $value : ($value === '' ? null : $value);
            }
            return $clean;
        }, $items));
    }

    /**
     * The member's daily goals, with defaults filled in.
     */
    public static function goals(int $memberId): array
    {
        $goal = NutritionGoal::where('member_id', $memberId)->first();

        return [
            'goals_set' => $goal !== null,
            'calories' => $goal?->calories ?? self::DEFAULT_CALORIES,
            'protein_g' => $goal?->protein_g,
            'carbs_g' => $goal?->carbs_g,
            'fat_g' => $goal?->fat_g,
            'water_ml' => $goal?->water_ml ?? self::DEFAULT_WATER_ML,
        ];
    }

    public static function imageUrl(?string $path, ?string $url): ?string
    {
        if ($path) {
            // Built from the request host so a trailing slash in APP_URL cannot break it.
            return url('storage/' . ltrim($path, '/'));
        }
        return $url ?: null;
    }

    public static function round(?float $value, int $decimals = 1): ?float
    {
        return $value === null ? null : round($value, $decimals);
    }

    private static function recipeOutput($model): array
    {
        return [
            'name' => $model->name,
            'description' => $model->description,
            'serving_label' => $model->serving_label,
            'nutrition_per_serving' => [
                'calories' => self::round($model->calories),
                'protein_g' => self::round($model->protein_g),
                'carbs_g' => self::round($model->carbs_g),
                'fat_g' => self::round($model->fat_g),
            ],
            'micronutrients' => $model->micronutrients ?? [],
            'ingredients' => $model->ingredients ?? [],
            'diet_tags' => $model->diet_tags ?? [],
            'allergens' => $model->allergens ?? [],
            'ready_in_minutes' => $model->ready_in_minutes,
            'difficulty' => $model->difficulty,
        ];
    }

    public static function presentMeal(Meal $meal): array
    {
        $servings = (float) $meal->servings;
        $total = fn ($v) => $v === null ? null : self::round($v * $servings);

        return array_merge([
            'id' => $meal->id,
            'source' => $meal->source,
            'spoonacular_id' => $meal->spoonacular_id,
            'meal_type' => $meal->meal_type,
            'meal_type_label' => self::MEAL_TYPES[$meal->meal_type] ?? $meal->meal_type,
            'meal_date' => $meal->meal_date?->format('Y-m-d'),
            'meal_time' => substr((string) $meal->meal_time, 0, 5),
            'servings' => self::round($servings, 2),
            'image' => self::imageUrl($meal->image_path, $meal->image_url),
            'has_uploaded_photo' => $meal->image_path !== null,
        ], self::recipeOutput($meal), [
            'nutrition_total' => [
                'calories' => $total($meal->calories),
                'protein_g' => $total($meal->protein_g),
                'carbs_g' => $total($meal->carbs_g),
                'fat_g' => $total($meal->fat_g),
            ],
            'created_at' => $meal->created_at?->toIso8601String(),
            'updated_at' => $meal->updated_at?->toIso8601String(),
        ]);
    }

    public static function presentFavorite(FavoriteRecipe $fav): array
    {
        return array_merge([
            'id' => $fav->id,
            'source' => 'spoonacular',
            'spoonacular_id' => $fav->spoonacular_id,
            'image' => $fav->image_url,
        ], self::recipeOutput($fav), [
            'favorited_at' => $fav->created_at?->toIso8601String(),
        ]);
    }
}
