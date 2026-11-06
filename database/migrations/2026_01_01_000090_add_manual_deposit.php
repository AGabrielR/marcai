<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('manual_deposit_enabled')->default(false)->after('quote_deposit_hours');
            $table->unsignedTinyInteger('manual_deposit_percent')->nullable()->after('manual_deposit_enabled');
            $table->decimal('manual_deposit_fixed', 8, 2)->nullable()->after('manual_deposit_percent');
            $table->unsignedSmallInteger('manual_deposit_hours')->default(2)->after('manual_deposit_fixed');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->decimal('deposit_requested', 10, 2)->nullable()->after('deposit_paid');
            $table->timestamp('deposit_due_at')->nullable()->after('deposit_requested');
            $table->timestamp('deposit_sent_at')->nullable()->after('deposit_due_at');
            $table->timestamp('deposit_refused_at')->nullable()->after('deposit_sent_at');
            $table->string('deposit_proof_path')->nullable()->after('deposit_refused_at');
            $table->string('deposit_proof_mime', 60)->nullable()->after('deposit_proof_path');

            $table->index(['deposit_due_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['deposit_due_at', 'status']);
            $table->dropColumn(['deposit_requested', 'deposit_due_at', 'deposit_sent_at', 'deposit_refused_at', 'deposit_proof_path', 'deposit_proof_mime']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['manual_deposit_enabled', 'manual_deposit_percent', 'manual_deposit_fixed', 'manual_deposit_hours']);
        });
    }
};
