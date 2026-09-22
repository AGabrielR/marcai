<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('author');
            $table->string('author_name')->nullable();
            $table->unsignedTinyInteger('score');
            $table->unsignedTinyInteger('ease_score')->nullable();
            $table->unsignedTinyInteger('system_score')->nullable();
            $table->unsignedTinyInteger('features_score')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'author']);
            $table->index(['appointment_id', 'author']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
