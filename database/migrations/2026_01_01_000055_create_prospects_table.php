<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->date('demo_expires_on')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('prospect_messages')->nullable();
        });

        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('demo_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('phone', 20)->nullable()->index();
            $table->string('instagram')->nullable()->index();
            $table->string('city')->nullable();
            $table->string('niche', 40);
            $table->string('color', 7)->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('follow_ups')->default(0);
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('last_contact_at')->nullable();
            $table->date('next_follow_up_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospects');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('prospect_messages');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('demo_expires_on');
        });
    }
};
