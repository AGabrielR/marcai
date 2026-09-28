<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedSmallInteger('uses_per_cycle')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('club_plan_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unique(['club_plan_id', 'service_id']);
        });

        Schema::create('club_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('club_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('status');
            $table->decimal('price', 10, 2);
            $table->date('started_on');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['customer_id', 'status']);
        });

        Schema::create('club_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('club_membership_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('amount', 10, 2);
            $table->timestamp('paid_at')->nullable();
            $table->unsignedTinyInteger('payment_method')->nullable();
            $table->timestamp('charged_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['club_membership_id', 'period_start']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('club_membership_id')->nullable()->after('customer_device_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('club_membership_id');
        });

        Schema::dropIfExists('club_charges');
        Schema::dropIfExists('club_memberships');
        Schema::dropIfExists('club_plan_service');
        Schema::dropIfExists('club_plans');
    }
};
