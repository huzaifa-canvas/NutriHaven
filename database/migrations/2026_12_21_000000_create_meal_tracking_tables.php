<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daily goals the member sets. No row (or a null column) means the default applies.
        Schema::create('member_nutrition_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->unique()->constrained('member', 'member_id')->onDelete('cascade');
            $table->unsignedInteger('calories')->nullable();
            $table->unsignedInteger('protein_g')->nullable();
            $table->unsignedInteger('carbs_g')->nullable();
            $table->unsignedInteger('fat_g')->nullable();
            $table->unsignedInteger('water_ml')->nullable();
            $table->timestamps();
        });

        // One row per logged meal. Spoonacular and manual meals share this table;
        // `source` only records where the data came from.
        // Nutrition is stored per serving; totals = per serving x servings.
        Schema::create('meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('member', 'member_id')->onDelete('cascade');
            $table->string('source', 20); // manual | spoonacular
            $table->unsignedBigInteger('spoonacular_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('meal_type', 20); // breakfast | lunch | dinner | snack
            $table->date('meal_date');
            $table->time('meal_time');
            $table->decimal('servings', 6, 2)->default(1);
            $table->string('serving_label', 100)->nullable(); // e.g. "serving (300 g)"
            $table->decimal('calories', 10, 2)->default(0);
            $table->decimal('protein_g', 10, 2)->nullable();
            $table->decimal('carbs_g', 10, 2)->nullable();
            $table->decimal('fat_g', 10, 2)->nullable();
            $table->json('micronutrients')->nullable();
            $table->json('ingredients')->nullable();
            $table->json('diet_tags')->nullable();
            $table->json('allergens')->nullable();
            $table->string('image_path')->nullable(); // uploaded photo (public disk)
            $table->string('image_url', 1000)->nullable(); // external image (Spoonacular)
            $table->unsignedInteger('ready_in_minutes')->nullable();
            $table->string('difficulty', 50)->nullable();
            $table->timestamps();

            $table->index(['member_id', 'meal_date']);
        });

        // Spoonacular recipes the member hearted, with a snapshot of the recipe
        // so the list shows without calling Spoonacular.
        Schema::create('favorite_recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('member', 'member_id')->onDelete('cascade');
            $table->unsignedBigInteger('spoonacular_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('serving_label', 100)->nullable();
            $table->decimal('calories', 10, 2)->default(0);
            $table->decimal('protein_g', 10, 2)->nullable();
            $table->decimal('carbs_g', 10, 2)->nullable();
            $table->decimal('fat_g', 10, 2)->nullable();
            $table->json('micronutrients')->nullable();
            $table->json('ingredients')->nullable();
            $table->json('diet_tags')->nullable();
            $table->json('allergens')->nullable();
            $table->string('image_url', 1000)->nullable();
            $table->unsignedInteger('ready_in_minutes')->nullable();
            $table->string('difficulty', 50)->nullable();
            $table->timestamps();

            $table->unique(['member_id', 'spoonacular_id']);
        });

        Schema::create('water_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('member', 'member_id')->onDelete('cascade');
            $table->date('log_date');
            $table->unsignedInteger('amount_ml');
            $table->timestamps();

            $table->index(['member_id', 'log_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('water_logs');
        Schema::dropIfExists('favorite_recipes');
        Schema::dropIfExists('meals');
        Schema::dropIfExists('member_nutrition_goals');
    }
};
