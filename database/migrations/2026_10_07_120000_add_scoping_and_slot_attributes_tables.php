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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('assigned_location_id')->nullable()->after('role')->constrained('parking_locations')->nullOnDelete();
        });

        Schema::table('parking_slots', function (Blueprint $table) {
            $table->string('slot_type')->default('regular')->after('vehicle_type');
            $table->string('charging_rate')->nullable()->after('is_ev');
            $table->decimal('charging_cost_per_hour', 8, 2)->nullable()->after('charging_rate');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('parking_slots', function (Blueprint $table) {
            $table->dropColumn(['slot_type', 'charging_rate', 'charging_cost_per_hour']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_location_id');
        });
    }
};
