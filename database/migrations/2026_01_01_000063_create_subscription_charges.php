<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('period', 7);
            $table->unsignedTinyInteger('cycle')->default(1);
            $table->decimal('amount', 10, 2)->default(0);
            $table->date('due_on');
            $table->timestamp('charged_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['subscription_id', 'period']);
        });

        $trials = DB::table('subscriptions')->where('status', 1)->whereNull('trial_ends_on')->whereNull('deleted_at')->get(['id', 'started_on']);

        foreach ($trials as $subscription) {
            $start = $subscription->started_on ? CarbonImmutable::parse($subscription->started_on) : CarbonImmutable::now();
            DB::table('subscriptions')->where('id', $subscription->id)->update(['trial_ends_on' => $start->addMonthNoOverflow()->toDateString()]);
        }

        if ($trials->isNotEmpty()) {
            Log::channel('deploy')->info('Assinaturas em teste ganharam a data do fim do mês grátis.', ['assinaturas' => $trials->count()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_charges');
    }
};
