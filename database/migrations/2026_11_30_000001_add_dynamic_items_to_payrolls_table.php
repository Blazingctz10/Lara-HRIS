<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            if (! Schema::hasColumn('payrolls', 'earnings_items')) {
                $table->json('earnings_items')->nullable()->after('overtime_pay');
            }
            if (! Schema::hasColumn('payrolls', 'deduction_items')) {
                $table->json('deduction_items')->nullable()->after('loan_deduction');
            }
            if (! Schema::hasColumn('payrolls', 'bank_account_display')) {
                $table->string('bank_account_display', 120)->nullable()->after('ptkp_status_used');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            foreach (['earnings_items', 'deduction_items', 'bank_account_display'] as $col) {
                if (Schema::hasColumn('payrolls', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
