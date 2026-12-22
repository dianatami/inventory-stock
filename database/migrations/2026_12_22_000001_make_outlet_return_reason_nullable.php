<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlet_returns', function (Blueprint $table) {
            $table->text('reason')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('outlet_returns')
            ->whereNull('reason')
            ->update(['reason' => 'Kondisi retur tercatat per produk.']);

        Schema::table('outlet_returns', function (Blueprint $table) {
            $table->text('reason')->nullable(false)->change();
        });
    }
};
