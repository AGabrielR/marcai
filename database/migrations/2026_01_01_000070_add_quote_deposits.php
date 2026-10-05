<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('pix_key', 140)->nullable();
            $table->string('pix_name', 120)->nullable();
            $table->unsignedSmallInteger('quote_deposit_hours')->default(24);
        });

        Schema::table('quote_requests', function (Blueprint $table) {
            $table->decimal('deposit', 10, 2)->nullable()->after('price');
            $table->timestamp('deposit_due_at')->nullable()->after('valid_until');
            $table->timestamp('deposit_sent_at')->nullable()->after('deposit_due_at');
            $table->timestamp('deposit_refused_at')->nullable()->after('deposit_sent_at');
            $table->timestamp('deposit_paid_at')->nullable()->after('deposit_refused_at');
            $table->foreignId('deposit_confirmed_by_id')->nullable()->after('deposit_paid_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->decimal('deposit_paid', 10, 2)->nullable()->after('club_amount');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('deposit_paid');
        });

        Schema::table('quote_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deposit_confirmed_by_id');
            $table->dropColumn(['deposit', 'deposit_due_at', 'deposit_sent_at', 'deposit_refused_at', 'deposit_paid_at']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['pix_key', 'pix_name', 'quote_deposit_hours']);
        });
    }
};
