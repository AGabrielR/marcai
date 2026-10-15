<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_charges', function (Blueprint $table) {
            $table->timestamp('renewal_alerted_at')->nullable()->after('charged_at');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('auto_renew_id', 64)->nullable()->after('cycle');
            $table->string('auto_renew_status', 20)->nullable()->after('auto_renew_id');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['auto_renew_id', 'auto_renew_status']);
        });

        Schema::table('club_charges', function (Blueprint $table) {
            $table->dropColumn('renewal_alerted_at');
        });
    }
};
