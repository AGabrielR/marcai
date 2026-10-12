<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            $table->boolean('deposit_to_self')->default(false)->after('photo_path');
            $table->string('pix_key', 140)->nullable()->after('deposit_to_self');
            $table->string('pix_name', 120)->nullable()->after('pix_key');
        });

        Schema::table('online_payments', function (Blueprint $table) {
            $table->foreignId('quote_request_id')->nullable()->after('club_charge_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quote_request_id');
        });

        Schema::table('professionals', function (Blueprint $table) {
            $table->dropColumn(['deposit_to_self', 'pix_key', 'pix_name']);
        });
    }
};
