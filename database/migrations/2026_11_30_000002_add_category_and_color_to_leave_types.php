<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            if (! Schema::hasColumn('leave_types', 'category')) {
                $table->string('category', 30)->default('reguler')->after('name');
            }
            if (! Schema::hasColumn('leave_types', 'badge_color')) {
                $table->string('badge_color', 20)->default('primary')->after('category');
            }
            if (! Schema::hasColumn('leave_types', 'deducts_annual_quota')) {
                $table->boolean('deducts_annual_quota')->default(true)->after('badge_color');
            }
        });
    }

    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            foreach (['category', 'badge_color', 'deducts_annual_quota'] as $col) {
                if (Schema::hasColumn('leave_types', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
