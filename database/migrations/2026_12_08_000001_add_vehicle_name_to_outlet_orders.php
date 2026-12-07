<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlet_orders', function (Blueprint $table) {
            $table->string('vehicle_name')->nullable()->after('driver_name');
        });
    }

    public function down(): void
    {
        Schema::table('outlet_orders', function (Blueprint $table) {
            $table->dropColumn('vehicle_name');
        });
    }
};
