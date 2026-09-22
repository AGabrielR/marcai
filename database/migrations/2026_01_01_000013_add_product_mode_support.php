<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedTinyInteger('mode')->default(1)->after('segment');
            $table->boolean('delivery_enabled')->default(false)->after('reviews_enabled');
            $table->decimal('delivery_fee', 10, 2)->nullable()->after('delivery_enabled');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->unsignedTinyInteger('fulfillment')->nullable()->after('professional_id');
            $table->string('delivery_address')->nullable()->after('fulfillment');
            $table->decimal('delivery_fee', 10, 2)->nullable()->after('delivery_address');
        });

        Schema::create('appointment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('total', 10, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_items');

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['fulfillment', 'delivery_address', 'delivery_fee']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['mode', 'delivery_enabled', 'delivery_fee']);
        });
    }
};
