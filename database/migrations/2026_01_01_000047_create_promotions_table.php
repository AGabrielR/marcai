<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description', 300)->nullable();
            $table->unsignedTinyInteger('discount_type');
            $table->decimal('discount_value', 10, 2);
            $table->unsignedTinyInteger('applies_by');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('code', 40)->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('promotion_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unique(['promotion_id', 'service_id']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->after('club_membership_id')->constrained()->nullOnDelete();
            $table->decimal('discount', 10, 2)->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn('discount');
        });

        Schema::dropIfExists('promotion_service');
        Schema::dropIfExists('promotions');
    }
};
