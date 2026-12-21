<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DataController;
use App\Http\Controllers\Api\Workout_Routine_Controller;
use App\Http\Controllers\Api\RepetitionController;
use App\Http\Controllers\Api\Exercise_Muscle_Controller;
use App\Http\Controllers\Api\ExerciseController;
use App\Http\Controllers\Api\User_Workout_Controller;
use App\Http\Controllers\Api\Tag;
use App\Http\Controllers\Api\MasterExerciseController;
use App\Http\Controllers\Api\WorkoutPlanController;
use App\Http\Controllers\Api\WorkoutLogController;
use App\Http\Controllers\Api\HealthDetailsController;
use App\Http\Controllers\Api\MealController;
use App\Http\Controllers\Api\FavoriteRecipeController;
use App\Http\Controllers\Api\WaterLogController;
use App\Http\Controllers\Api\NutritionGoalController;

Route::fallback(function(){
    return response()->json([
        'status' => false,
        'message' => 'API route not found.',
    ], 404);
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(
    function () {

        Route::get('/exercises/{id}', [ExerciseController::class, 'show']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/user', function (Request $request) {
            return response()->json(['user' => $request->user()]);
        });

        Route::get('/videos', [DataController::class, 'workout_videos']);
        Route::get('/category', [DataController::class, 'category']);
        Route::get('/muscle', [DataController::class, 'muscle']);
        Route::get('/nutriheaven-exercise', [DataController::class, 'nutriheaven_exercise']);

        Route::post('/post-workout-routine', [Workout_Routine_Controller::class, 'store_routine']);
        Route::post('/post-repetition', [RepetitionController::class, 'store_repetition']);
        Route::post('/post-exercise-muscle', [Exercise_Muscle_Controller::class, 'store_exercise_muscle']);
        Route::post('/post-exercise', [ExerciseController::class, 'store_exercise']);
        Route::post('/user-workout', [User_Workout_Controller::class, 'store_user_workout']);
        Route::post('/post-tag', [Tag::class, 'store_tag']);

        // Master Data Routes
        Route::get('/master-exercise', [MasterExerciseController::class, 'index']);
        Route::get('/muscle-group', [MasterExerciseController::class, 'muscleGroups']);

        // Workout Plans
        Route::prefix('workout-plans')->group(function () {
            Route::get('/list', [WorkoutPlanController::class, 'index']);
            Route::post('/create', [WorkoutPlanController::class, 'store']);
            Route::get('/{id}', [WorkoutPlanController::class, 'show']);
            Route::post('/update/{id}', [WorkoutPlanController::class, 'update']);
            Route::post('/delete/{id}', [WorkoutPlanController::class, 'destroy']);
        });
        
        // Health Details (onboarding after register + My Profile edit)
        Route::prefix('health-details')->group(function () {
            Route::get('/options', [HealthDetailsController::class, 'options']);
            Route::get('/', [HealthDetailsController::class, 'show']);
            Route::post('/', [HealthDetailsController::class, 'store']);
        });

        // Meal Tracking (Spoonacular + manual meals are treated the same)
        Route::prefix('meals')->group(function () {
            Route::get('/periods', [MealController::class, 'periods']);
            Route::get('/summary', [MealController::class, 'summary']);
            Route::get('/list', [MealController::class, 'index']);
            Route::get('/recent', [MealController::class, 'recent']);
            Route::post('/create', [MealController::class, 'store']);

            // Favorite (hearted) Spoonacular recipes
            Route::prefix('favorites')->group(function () {
                Route::get('/list', [FavoriteRecipeController::class, 'index']);
                Route::get('/check/{spoonacularId}', [FavoriteRecipeController::class, 'check'])->whereNumber('spoonacularId');
                Route::post('/create', [FavoriteRecipeController::class, 'store']);
                Route::post('/delete/{spoonacularId}', [FavoriteRecipeController::class, 'destroy'])->whereNumber('spoonacularId');
            });

            Route::get('/{id}', [MealController::class, 'show'])->whereNumber('id');
            Route::post('/update/{id}', [MealController::class, 'update'])->whereNumber('id');
            Route::post('/delete/{id}', [MealController::class, 'destroy'])->whereNumber('id');
        });

        // Water Intake
        Route::prefix('water')->group(function () {
            Route::get('/list', [WaterLogController::class, 'index']);
            Route::post('/create', [WaterLogController::class, 'store']);
            Route::post('/delete/{id}', [WaterLogController::class, 'destroy'])->whereNumber('id');
        });

        // Daily nutrition goals (calories, macros, water)
        Route::get('/nutrition-goals', [NutritionGoalController::class, 'show']);
        Route::post('/nutrition-goals', [NutritionGoalController::class, 'store']);

        // Workout Logs
        Route::prefix('workout-logs')->group(function () {
            Route::post('/create', [WorkoutLogController::class, 'store']);
            Route::get('/history', [WorkoutLogController::class, 'history']);
            Route::get('/insights', [WorkoutLogController::class, 'insights']);
        });
    }
);


