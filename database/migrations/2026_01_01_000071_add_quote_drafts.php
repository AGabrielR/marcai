<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_requests', function (Blueprint $table) {
            $table->boolean('needs_draft')->default(false)->after('sessions');
            $table->text('draft_note')->nullable()->after('deposit_confirmed_by_id');
            $table->timestamp('draft_sent_at')->nullable()->after('draft_note');
            $table->text('draft_feedback')->nullable()->after('draft_sent_at');
            $table->timestamp('draft_feedback_at')->nullable()->after('draft_feedback');
            $table->timestamp('draft_approved_at')->nullable()->after('draft_feedback_at');
        });
    }

    public function down(): void
    {
        Schema::table('quote_requests', function (Blueprint $table) {
            $table->dropColumn(['needs_draft', 'draft_note', 'draft_sent_at', 'draft_feedback', 'draft_feedback_at', 'draft_approved_at']);
        });
    }
};
