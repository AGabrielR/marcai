<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_standing_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('club_membership_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->unsignedTinyInteger('fulfillment');
            $table->text('delivery_address')->nullable();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('club_standing_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_standing_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('club_standing_order_id')->nullable()->after('club_amount')->constrained()->nullOnDelete();
            $table->unique(['club_standing_order_id', 'scheduled_date']);
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique(['club_standing_order_id', 'scheduled_date']);
            $table->dropConstrainedForeignId('club_standing_order_id');
        });

        Schema::dropIfExists('club_standing_order_items');
        Schema::dropIfExists('club_standing_orders');
    }
};
