<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ramadan / Dhul Hijjah daily gifts on PayPal must stop by themselves, so a plan can now
 * have a fixed number of billing cycles (0 = until cancelled, as before).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paypal_plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('total_cycles')->default(0)->after('setup_fee');
            $table->dropUnique(['mode', 'currency', 'amount', 'interval', 'setup_fee']);
            $table->unique(['mode', 'currency', 'amount', 'interval', 'setup_fee', 'total_cycles'], 'paypal_plans_plan_unique');
        });
    }

    public function down(): void
    {
        Schema::table('paypal_plans', function (Blueprint $table) {
            $table->dropUnique('paypal_plans_plan_unique');
            $table->unique(['mode', 'currency', 'amount', 'interval', 'setup_fee']);
            $table->dropColumn('total_cycles');
        });
    }
};
