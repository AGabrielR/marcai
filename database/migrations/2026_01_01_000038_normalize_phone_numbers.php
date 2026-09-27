<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    protected array $formatted = [
        'tenants' => 'phone',
        'professionals' => 'phone',
        'partners' => 'phone',
        'appointments' => 'customer_phone',
        'appointment_series' => 'customer_phone',
    ];

    public function up(): void
    {
        foreach ($this->formatted as $table => $column) {
            DB::table($table)->whereNotNull($column)->orderBy('id')->chunkById(500, function ($rows) use ($table, $column) {
                foreach ($rows as $row) {
                    $normalized = Phone::format($row->{$column});

                    if ($normalized !== $row->{$column}) {
                        DB::table($table)->where('id', $row->id)->update([$column => $normalized]);
                    }
                }
            });
        }

        DB::table('users')->whereNotNull('phone')->orderBy('id')->chunkById(500, function ($users) {
            foreach ($users as $user) {
                $normalized = Phone::normalize($user->phone);

                if ($normalized === $user->phone) {
                    continue;
                }

                $taken = DB::table('users')->where('phone', $normalized)->where('id', '!=', $user->id)->value('id');

                if ($taken) {
                    Log::warning('Telefone de usuario nao normalizado: outro usuario ja usa o numero com o nono digito.', [
                        'user_id' => $user->id,
                        'conflicts_with' => $taken,
                    ]);

                    continue;
                }

                DB::table('users')->where('id', $user->id)->update(['phone' => $normalized]);
            }
        });
    }

    public function down(): void
    {
    }
};
