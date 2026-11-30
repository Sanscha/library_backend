<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Course;
use App\Models\HostelRoom;
use App\Models\Library;
use App\Models\MessMenu;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CategoryAndListingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Seed Core Categories
        $categories = Category::seedDefaults();
        $libraryCat = $categories[Category::SLUG_LIBRARY];
        $classesCat = $categories[Category::SLUG_CLASSES];
        $hostelCat = $categories[Category::SLUG_HOSTEL];
        $messCat = $categories[Category::SLUG_MESS];

        // 2. Associate any existing libraries with the Library category
        Library::whereNull('category_id')->orWhere('category', 'library')->update([
            'category_id' => $libraryCat->id,
            'category' => Category::SLUG_LIBRARY,
        ]);

        // 3. Create or find sample owner for Classes
        $classesOwner = User::firstOrCreate(
            ['email' => 'classes.owner@ezpoint.in'],
            [
                'name' => 'Prof. Ramesh Kulkarni',
                'phone' => '9822011223',
                'role' => 'manager',
                'status' => 'active',
                'password' => Hash::make('password123'),
                'email_verified_at' => now(),
            ]
        );

        // 4. Seed Classes Listing
        $classesListing = Library::firstOrCreate(
            ['slug' => 'apex-civil-services-academy'],
            [
                'user_id' => $classesOwner->id,
                'category_id' => $classesCat->id,
                'category' => Category::SLUG_CLASSES,
                'name' => 'Apex Civil Services Academy & Coaching',
                'image' => 'https://images.unsplash.com/photo-1524178232363-1fb2b075b655?auto=format&fit=crop&w=1200&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1524178232363-1fb2b075b655?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1577896851231-70ef18881754?auto=format&fit=crop&w=1200&q=80',
                ],
                'address' => 'Plot 42, FC Road, Shivaji Nagar',
                'city' => 'Pune',
                'state' => 'Maharashtra',
                'pincode' => '411005',
                'latitude' => 18.5204,
                'longitude' => 73.8567,
                'phone' => '9822011223',
                'email' => 'admissions@apexacademy.in',
                'description' => 'Premier training institute for MPSC, UPSC, Banking, and SSC exams. Equipped with smart interactive classrooms, experienced mentors, complete study material, and regular mock tests.',
                'amenities' => [
                    'Smart Classrooms',
                    'Library Access',
                    'Personal Mentorship',
                    'Free Demo Classes',
                    'Test Series & Analysis',
                    'AC Study Rooms',
                    'Air Conditioned',
                ],
                'operating_hours' => [
                    'opening_time' => '07:30',
                    'closing_time' => '21:00',
                    'days_open' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
                ],
                'courses_offered' => [
                    'MPSC Rajyaseva Comprehensive Batch',
                    'UPSC Prelims + Mains Foundation',
                    'Combined Group B & C Exam Batch',
                    'Banking PO & Clerical Fast-Track',
                ],
                'batch_timings' => [
                    ['batch' => 'Morning Batch', 'time' => '08:00 AM - 11:30 AM'],
                    ['batch' => 'Afternoon Batch', 'time' => '01:30 PM - 05:00 PM'],
                    ['batch' => 'Evening Working Professional', 'time' => '06:00 PM - 09:00 PM'],
                ],
                'demo_class_available' => true,
                'faculty_details' => 'Faculty includes former administrative officers, top rankers, and subject matter experts with 10+ years of teaching excellence.',
                'contact_person' => 'Prof. Ramesh Kulkarni',
                'website' => 'https://apexacademy.ezpoint.in',
                'is_featured' => true,
                'payment_status' => 'paid',
                'status' => 'active',
            ]
        );

        // Seed Courses for Classes
        if ($classesListing->courses()->count() === 0) {
            Course::create([
                'library_id' => $classesListing->id,
                'title' => 'MPSC State Services Prelims + Mains (1 Year)',
                'code' => 'MPSC-2027',
                'description' => 'Complete coverage of General Studies Papers I-IV, CSAT, Marathi & English writing, weekly answer review, and current affairs capsules.',
                'duration_months' => 12,
                'fee' => 45000.00,
                'discounted_fee' => 38000.00,
                'batch_timing' => '08:00 AM - 11:30 AM',
                'instructor_name' => 'Prof. Ramesh Kulkarni & Team',
                'max_students' => 80,
                'enrolled_students' => 42,
                'status' => 'open',
                'is_active' => true,
            ]);

            Course::create([
                'library_id' => $classesListing->id,
                'title' => 'Combined Group B & C (Non-Gazetted) Fast Track',
                'code' => 'GRP-BC-06',
                'description' => 'Targeted 6-month revision batch with 50+ full-length sectional mock tests and shortcut problem-solving techniques for Aptitude & Reasoning.',
                'duration_months' => 6,
                'fee' => 22000.00,
                'discounted_fee' => 18500.00,
                'batch_timing' => '01:30 PM - 05:00 PM',
                'instructor_name' => 'Dr. Sachin Patil',
                'max_students' => 100,
                'enrolled_students' => 68,
                'status' => 'open',
                'is_active' => true,
            ]);
        }

        // 5. Create or find sample owner for Hostel
        $hostelOwner = User::firstOrCreate(
            ['email' => 'hostel.owner@ezpoint.in'],
            [
                'name' => 'Sunita More',
                'phone' => '9881023456',
                'role' => 'manager',
                'status' => 'active',
                'password' => Hash::make('password123'),
                'email_verified_at' => now(),
            ]
        );

        // 6. Seed Hostel & PG Listing
        $hostelListing = Library::firstOrCreate(
            ['slug' => 'sai-shradha-executive-student-pg'],
            [
                'user_id' => $hostelOwner->id,
                'category_id' => $hostelCat->id,
                'category' => Category::SLUG_HOSTEL,
                'name' => 'Sai Shradha Executive Student PG & Hostel',
                'image' => 'https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=1200&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1595526114035-0d45ed16cfbf?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1540518614846-7ede433c4ef4?auto=format&fit=crop&w=1200&q=80',
                ],
                'address' => 'Near Modern College, Off JM Road, Shivajinagar',
                'city' => 'Pune',
                'state' => 'Maharashtra',
                'pincode' => '411005',
                'latitude' => 18.5284,
                'longitude' => 73.8488,
                'phone' => '9881023456',
                'email' => 'stay@saishradhapg.com',
                'description' => 'Safe, clean and modern student PG offering single, double and triple sharing AC/Non-AC rooms with attached washrooms, high-speed Wi-Fi, daily housekeeping, RO water, and bi-monthly pest control.',
                'amenities' => [
                    'High-Speed Wi-Fi',
                    'Air Conditioned',
                    'Attached Washrooms',
                    'Hot Water Geyser',
                    'RO Drinking Water',
                    'Daily Housekeeping',
                    '24x7 CCTV & Security',
                    'Power Backup',
                    'Washing Machine',
                ],
                'operating_hours' => [
                    'opening_time' => '06:00',
                    'closing_time' => '22:30',
                    'days_open' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                ],
                'hostel_type' => 'boys',
                'room_types' => ['Single Private Room', '2-Sharing Room', '3-Sharing Room'],
                'monthly_rent_starting' => 4500.00,
                'security_deposit' => 3000.00,
                'curfew_time' => '10:30 PM',
                'food_included' => true,
                'contact_person' => 'Mrs. Sunita More',
                'website' => 'https://saishradhapg.ezpoint.in',
                'is_featured' => true,
                'payment_status' => 'paid',
                'status' => 'active',
            ]
        );

        // Seed Hostel Rooms
        if ($hostelListing->hostelRooms()->count() === 0) {
            HostelRoom::create([
                'library_id' => $hostelListing->id,
                'room_number' => '101',
                'room_type' => '2_sharing',
                'total_beds' => 2,
                'available_beds' => 1,
                'rent_per_bed' => 6500.00,
                'deposit_amount' => 4000.00,
                'is_ac' => true,
                'has_attached_bathroom' => true,
                'has_balcony' => true,
                'amenities' => ['AC', 'Cupboard', 'Study Table', 'Hot Water'],
                'status' => 'available',
            ]);

            HostelRoom::create([
                'library_id' => $hostelListing->id,
                'room_number' => '204',
                'room_type' => '3_sharing',
                'total_beds' => 3,
                'available_beds' => 2,
                'rent_per_bed' => 4800.00,
                'deposit_amount' => 3000.00,
                'is_ac' => false,
                'has_attached_bathroom' => true,
                'has_balcony' => false,
                'amenities' => ['Personal Locker', 'Study Lamp', 'Wi-Fi'],
                'status' => 'available',
            ]);
        }

        // 7. Create or find sample owner for Mess
        $messOwner = User::firstOrCreate(
            ['email' => 'mess.owner@ezpoint.in'],
            [
                'name' => 'Ganesh Deshmukh',
                'phone' => '9890123789',
                'role' => 'manager',
                'status' => 'active',
                'password' => Hash::make('password123'),
                'email_verified_at' => now(),
            ]
        );

        // 8. Seed Mess & Dining Listing
        $messListing = Library::firstOrCreate(
            ['slug' => 'annapurna-student-mess-and-tiffin'],
            [
                'user_id' => $messOwner->id,
                'category_id' => $messCat->id,
                'category' => Category::SLUG_MESS,
                'name' => 'Annapurna Student Mess & Tiffin Center',
                'image' => 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=1200&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1565299585323-38d6b0865b47?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1589302168068-964664d93dc0?auto=format&fit=crop&w=1200&q=80',
                ],
                'address' => 'Gokhale Nagar, Near SPPU Back Gate',
                'city' => 'Pune',
                'state' => 'Maharashtra',
                'pincode' => '411016',
                'latitude' => 18.5362,
                'longitude' => 73.8320,
                'phone' => '9890123789',
                'email' => 'annapurna.tiffin@gmail.com',
                'description' => 'Hygienic and healthy home-style student dining service. Pure veg Maharashtrian & North Indian food prepared daily with organic spices and refined oil. Special sweet dish on Sundays.',
                'amenities' => [
                    'Unlimited Roti & Rice',
                    'Pure Veg Kitchen',
                    'RO Drinking Water',
                    'Tiffin Delivery to Hostels',
                    'Spacious Dining Hall',
                    'Weekly Sunday Feast',
                ],
                'operating_hours' => [
                    'opening_time' => '11:00',
                    'closing_time' => '22:30',
                    'days_open' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                ],
                'mess_type' => 'pure_veg',
                'meal_offerings' => ['Lunch', 'Dinner', 'Daily Diet Thali', 'Monthly Unlimited Pass'],
                'monthly_mess_rate' => 2800.00,
                'daily_diet_rate' => 90.00,
                'delivery_available' => true,
                'contact_person' => 'Ganesh Deshmukh',
                'website' => 'https://annapurna.ezpoint.in',
                'is_featured' => true,
                'payment_status' => 'paid',
                'status' => 'active',
            ]
        );

        // Seed Mess Menus / Diet Plans
        if ($messListing->messMenus()->count() === 0) {
            MessMenu::create([
                'library_id' => $messListing->id,
                'plan_name' => 'Monthly Unlimited Thali Pass (2 Meals Daily)',
                'meal_type' => 'lunch_and_dinner',
                'diet_category' => 'pure_veg',
                'price_per_month' => 2800.00,
                'price_per_meal' => 70.00,
                'menu_items' => [
                    'Unlimited Wheat Chapati / Roti',
                    'Steamed Basmati Rice',
                    'Dal Tadka / Kadhai Dal',
                    '2 Fresh Seasonal Sabji (1 Gravy + 1 Dry)',
                    'Fresh Salad, Papad & Pickle',
                    'Gulab Jamun / Kheer on Sundays',
                ],
                'delivery_available' => true,
                'is_active' => true,
            ]);

            MessMenu::create([
                'library_id' => $messListing->id,
                'plan_name' => 'Single Meal Daily Pass (Lunch OR Dinner)',
                'meal_type' => 'lunch',
                'diet_category' => 'pure_veg',
                'price_per_month' => 1600.00,
                'price_per_meal' => 80.00,
                'menu_items' => [
                    '4 Chapatis',
                    'Rice & Dal',
                    '1 Seasonal Sabji',
                    'Salad & Pickle',
                ],
                'delivery_available' => true,
                'is_active' => true,
            ]);
        }
    }
}
