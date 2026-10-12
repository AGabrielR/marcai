<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedTinyInteger('payment_gateway')->nullable();
            $table->text('payment_credentials')->nullable();
            $table->string('payment_account_label', 150)->nullable();
            $table->unsignedTinyInteger('online_payment_mode')->default(1);
            $table->unsignedTinyInteger('online_payment_deposit_percent')->nullable();
            $table->unsignedSmallInteger('online_payment_hold_minutes')->default(15);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dateTime('payment_due_at')->nullable()->index();
        });

        Schema::table('club_charges', function (Blueprint $table) {
            $table->string('pay_token', 40)->nullable()->unique();
        });

        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('club_charge_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('gateway');
            $table->string('external_id', 64)->nullable();
            $table->unsignedTinyInteger('status');
            $table->decimal('amount', 10, 2);
            $table->decimal('fee', 10, 2)->nullable();
            $table->decimal('net_amount', 10, 2)->nullable();
            $table->text('pix_code')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'status']);
            $table->index(['gateway', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');

        Schema::table('club_charges', function (Blueprint $table) {
            $table->dropUnique(['pay_token']);
            $table->dropColumn('pay_token');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['payment_due_at']);
            $table->dropColumn('payment_due_at');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['payment_gateway', 'payment_credentials', 'payment_account_label', 'online_payment_mode', 'online_payment_deposit_percent', 'online_payment_hold_minutes']);
        });
    }
};
