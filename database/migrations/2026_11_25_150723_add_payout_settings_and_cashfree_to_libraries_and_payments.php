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
        // 1. Add Payout settings (UPI & Bank details) to libraries
        Schema::table('libraries', function (Blueprint $table) {
            $table->string('payout_method', 30)->default('upi')->after('registration_fee');
            $table->string('payout_upi_id')->nullable()->after('payout_method');
            $table->string('bank_account_number', 50)->nullable()->after('payout_upi_id');
            $table->string('bank_ifsc', 20)->nullable()->after('bank_account_number');
            $table->string('bank_account_holder_name', 150)->nullable()->after('bank_ifsc');
            $table->string('bank_name', 150)->nullable()->after('bank_account_holder_name');
            $table->decimal('platform_commission_percent', 5, 2)->default(0.00)->after('bank_name');
        });

        // 2. Add Cashfree tracking columns to payments table
        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_method', 50)->default('cash')->change();
            $table->string('cashfree_order_id', 100)->nullable()->after('transaction_id');
            $table->string('cashfree_payment_id', 100)->nullable()->after('cashfree_order_id');
        });

        // 3. Create Payouts table to track automated/manual transfers of pass fees to library owners
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->onDelete('cascade');
            $table->foreignId('library_id')->constrained('libraries')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->decimal('amount', 10, 2);
            $table->decimal('platform_fee', 10, 2)->default(0.00);
            $table->string('currency', 10)->default('INR');
            $table->string('transfer_mode', 30)->default('upi'); // upi, bank_transfer
            $table->string('destination', 255); // UPI ID or Account Number
            $table->string('beneficiary_name', 255)->nullable();
            $table->string('cashfree_transfer_id', 100)->nullable()->index();
            $table->string('cashfree_reference_id', 100)->nullable()->index();
            $table->string('status', 30)->default('pending'); // pending, processing, transferred, failed
            $table->text('failure_reason')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('transferred_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payouts');

        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'cashfree_order_id')) {
                $table->dropColumn(['cashfree_order_id', 'cashfree_payment_id']);
            }
        });

        Schema::table('libraries', function (Blueprint $table) {
            $table->dropColumn([
                'payout_method',
                'payout_upi_id',
                'bank_account_number',
                'bank_ifsc',
                'bank_account_holder_name',
                'bank_name',
                'platform_commission_percent',
            ]);
        });
    }
};
