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
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedInteger('overstay_minutes')->default(0)->after('payment_status');
            $table->decimal('overstay_amount', 8, 2)->default(0.00)->after('overstay_minutes');
            $table->decimal('refund_amount', 8, 2)->default(0.00)->after('overstay_amount');
            $table->string('transaction_id')->nullable()->after('refund_amount');
            $table->string('payment_method')->nullable()->after('transaction_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'overstay_minutes',
                'overstay_amount',
                'refund_amount',
                'transaction_id',
                'payment_method',
            ]);
        });
    }
};
