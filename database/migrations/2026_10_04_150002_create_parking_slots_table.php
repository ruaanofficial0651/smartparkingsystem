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
        Schema::create('parking_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parking_location_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('floor')->default('Ground');
            $table->string('zone')->default('General');
            $table->string('vehicle_type')->default('any');
            $table->boolean('is_ev')->default(false);
            $table->string('status')->default('available');
            $table->unique(['parking_location_id', 'code']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('parking_slots');
    }
};
