<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('travel_minutes');
            $table->decimal('fee', 10, 2)->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'active']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('home_service_enabled')->default(false);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->unsignedTinyInteger('place')->default(1)->after('slots');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('service_area_id')->nullable()->after('location_id')->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('travel_slots')->default(0)->after('slots');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_area_id');
            $table->dropColumn('travel_slots');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('place');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('home_service_enabled');
        });

        Schema::dropIfExists('service_areas');
    }
};
