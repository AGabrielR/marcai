<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funnel_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('source', 30);
            $table->unsignedTinyInteger('event');
            $table->unsignedInteger('count')->default(0);
            $table->timestamps();

            $table->unique(['date', 'source', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('funnel_daily');
    }
};
