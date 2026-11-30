<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Categories Table (Classes, Hostel, Mess, Library)
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon')->nullable();
            $table->text('description')->nullable();
            $table->string('badge_text')->nullable();
            $table->string('color')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // 2. Extend Libraries (Listings) with category & category-specific attributes
        Schema::table('libraries', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('user_id')->constrained('categories')->nullOnDelete();
            $table->string('category')->default('library')->after('category_id')->index();

            // Category: Classes / Institutes
            $table->json('courses_offered')->nullable()->after('amenities');
            $table->json('batch_timings')->nullable()->after('courses_offered');
            $table->boolean('demo_class_available')->default(false)->after('batch_timings');
            $table->text('faculty_details')->nullable()->after('demo_class_available');

            // Category: Hostel / PG
            $table->string('hostel_type')->nullable()->after('faculty_details'); // boys, girls, co_ed
            $table->json('room_types')->nullable()->after('hostel_type');
            $table->decimal('monthly_rent_starting', 10, 2)->nullable()->after('room_types');
            $table->decimal('security_deposit', 10, 2)->nullable()->after('monthly_rent_starting');
            $table->string('curfew_time')->nullable()->after('security_deposit');
            $table->boolean('food_included')->default(false)->after('curfew_time');

            // Category: Mess & Dining
            $table->string('mess_type')->nullable()->after('food_included'); // pure_veg, veg_non_veg, jain
            $table->json('meal_offerings')->nullable()->after('mess_type');
            $table->decimal('monthly_mess_rate', 10, 2)->nullable()->after('meal_offerings');
            $table->decimal('daily_diet_rate', 10, 2)->nullable()->after('monthly_mess_rate');
            $table->boolean('delivery_available')->default(false)->after('daily_diet_rate');

            // General listing enhancements
            $table->string('contact_person')->nullable()->after('delivery_available');
            $table->string('website')->nullable()->after('contact_person');
            $table->boolean('is_featured')->default(false)->after('website');
        });

        // 3. Courses Table (for Coaching Classes & Training Institutes)
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_id')->constrained('libraries')->cascadeOnDelete();
            $table->string('title');
            $table->string('code')->nullable();
            $table->text('description')->nullable();
            $table->integer('duration_months')->default(6);
            $table->decimal('fee', 10, 2)->default(0);
            $table->decimal('discounted_fee', 10, 2)->nullable();
            $table->string('batch_timing')->nullable();
            $table->string('instructor_name')->nullable();
            $table->integer('max_students')->nullable();
            $table->integer('enrolled_students')->default(0);
            $table->string('status')->default('open'); // open, ongoing, closed
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 4. Hostel Rooms Table (for Hostel & PG Accommodations)
        Schema::create('hostel_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_id')->constrained('libraries')->cascadeOnDelete();
            $table->string('room_number');
            $table->string('room_type')->default('2_sharing'); // single, 2_sharing, 3_sharing, 4_sharing
            $table->integer('total_beds')->default(2);
            $table->integer('available_beds')->default(2);
            $table->decimal('rent_per_bed', 10, 2)->default(0);
            $table->decimal('deposit_amount', 10, 2)->default(0);
            $table->boolean('is_ac')->default(false);
            $table->boolean('has_attached_bathroom')->default(true);
            $table->boolean('has_balcony')->default(false);
            $table->json('amenities')->nullable();
            $table->string('status')->default('available'); // available, full, maintenance
            $table->timestamps();
        });

        // 5. Mess Menus & Diet Plans Table (for Student Mess & Tiffin Services)
        Schema::create('mess_menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_id')->constrained('libraries')->cascadeOnDelete();
            $table->string('plan_name');
            $table->string('meal_type')->default('lunch_and_dinner'); // breakfast, lunch, dinner, lunch_and_dinner, all_three
            $table->string('diet_category')->default('veg'); // pure_veg, veg_non_veg, jain
            $table->decimal('price_per_month', 10, 2)->nullable();
            $table->decimal('price_per_meal', 10, 2)->nullable();
            $table->json('menu_items')->nullable();
            $table->boolean('delivery_available')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mess_menus');
        Schema::dropIfExists('hostel_rooms');
        Schema::dropIfExists('courses');

        Schema::table('libraries', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropColumn([
                'category_id',
                'category',
                'courses_offered',
                'batch_timings',
                'demo_class_available',
                'faculty_details',
                'hostel_type',
                'room_types',
                'monthly_rent_starting',
                'security_deposit',
                'curfew_time',
                'food_included',
                'mess_type',
                'meal_offerings',
                'monthly_mess_rate',
                'daily_diet_rate',
                'delivery_available',
                'contact_person',
                'website',
                'is_featured',
            ]);
        });

        Schema::dropIfExists('categories');
    }
};
