<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('phone', 11)->nullable()->change();
            $table->foreignId('guardian_id')->nullable()->after('tenant_id')->constrained('customers')->nullOnDelete();
            $table->json('aliases')->nullable()->after('name');
            $table->timestamp('reviewed_at')->nullable()->after('aliases');
        });

        DB::table('customers')->whereNull('reviewed_at')->update(['reviewed_at' => now()]);

        Schema::table('appointments', function (Blueprint $table) {
            $table->boolean('customer_unsure')->default(false)->after('customer_id');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('customer_unsure');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guardian_id');
            $table->dropColumn(['aliases', 'reviewed_at']);
        });
    }
};
