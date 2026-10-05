<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedTinyInteger('quote_form')->nullable()->after('slots');
        });

        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professional_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 24)->unique();
            $table->unsignedTinyInteger('status');
            $table->string('customer_name');
            $table->string('customer_phone', 20);
            $table->text('description');
            $table->json('details')->nullable();
            $table->json('preferred_days')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedTinyInteger('sessions')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('responded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('valid_until')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('quote_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('kind');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('quote_request_id')->nullable()->after('series_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quote_request_id');
        });

        Schema::dropIfExists('quote_attachments');
        Schema::dropIfExists('quote_requests');

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('quote_form');
        });
    }
};
