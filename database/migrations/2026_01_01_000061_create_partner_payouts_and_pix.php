<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('pix_key', 140)->nullable();
            $table->string('pix_name', 120)->nullable();
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->text('pix_monthly_code')->nullable();
            $table->string('pix_monthly_qr')->nullable();
            $table->text('pix_annual_code')->nullable();
            $table->string('pix_annual_qr')->nullable();
        });

        Schema::create('partner_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->char('period', 7);
            $table->decimal('amount', 10, 2)->default(0);
            $table->json('details')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['partner_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_payouts');

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['pix_monthly_code', 'pix_monthly_qr', 'pix_annual_code', 'pix_annual_qr']);
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['pix_key', 'pix_name']);
        });
    }
};
