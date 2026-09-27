<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class CustomerBackfill
{
    public function run(): array
    {
        $result = [
            'customers_created' => 0,
            'appointments_linked' => 0,
            'series_linked' => 0,
            'skipped' => 0,
        ];

        $groups = [];

        DB::table('appointments')
            ->whereNull('customer_id')
            ->orderBy('id')
            ->select(['id', 'tenant_id', 'customer_name', 'customer_phone', 'customer_email', 'scheduled_date', 'start_time'])
            ->chunkById(500, function ($rows) use (&$groups, &$result) {
                foreach ($rows as $row) {
                    $phone = $this->key($row->customer_phone);

                    if ($phone === null) {
                        $result['skipped']++;

                        continue;
                    }

                    $groups[$row->tenant_id.'|'.$phone] = $this->merge(
                        $groups[$row->tenant_id.'|'.$phone] ?? ['tenant_id' => $row->tenant_id, 'phone' => $phone, 'ids' => []],
                        $row
                    );
                }
            });

        foreach ($groups as $group) {
            $customerId = $this->customerFor($group['tenant_id'], $group['phone'], $group['name'], $group['email'], $result);

            foreach (array_chunk($group['ids'], 500) as $ids) {
                $result['appointments_linked'] += DB::table('appointments')
                    ->whereIn('id', $ids)
                    ->whereNull('customer_id')
                    ->update(['customer_id' => $customerId]);
            }
        }

        DB::table('appointment_series')
            ->whereNull('customer_id')
            ->orderBy('id')
            ->select(['id', 'tenant_id', 'customer_name', 'customer_phone', 'customer_email'])
            ->chunkById(500, function ($rows) use (&$result) {
                foreach ($rows as $row) {
                    $phone = $this->key($row->customer_phone);

                    if ($phone === null) {
                        continue;
                    }

                    $customerId = $this->customerFor($row->tenant_id, $phone, $row->customer_name, $row->customer_email, $result);

                    $result['series_linked'] += DB::table('appointment_series')
                        ->where('id', $row->id)
                        ->whereNull('customer_id')
                        ->update(['customer_id' => $customerId]);
                }
            });

        return $result;
    }

    protected function key(?string $phone): ?string
    {
        $normalized = Phone::normalize($phone);

        return $normalized !== null && in_array(strlen($normalized), [10, 11], true) ? $normalized : null;
    }

    protected function merge(array $group, object $row): array
    {
        $moment = substr((string) $row->scheduled_date, 0, 10).' '.substr((string) $row->start_time, 0, 5).' '.str_pad((string) $row->id, 12, '0', STR_PAD_LEFT);

        if (! isset($group['moment']) || $moment > $group['moment']) {
            $group['moment'] = $moment;
            $group['name'] = $row->customer_name;
        }

        if (filled($row->customer_email) && (! isset($group['email_moment']) || $moment > $group['email_moment'])) {
            $group['email_moment'] = $moment;
            $group['email'] = $row->customer_email;
        }

        $group['email'] ??= null;
        $group['ids'][] = $row->id;

        return $group;
    }

    protected function customerFor(int $tenantId, string $phone, ?string $name, ?string $email, array &$result): int
    {
        $existing = DB::table('customers')->where('tenant_id', $tenantId)->where('phone', $phone)->value('id');

        if ($existing) {
            return $existing;
        }

        $result['customers_created']++;

        return DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'phone' => $phone,
            'name' => filled($name) ? $name : Phone::format($phone),
            'email' => filled($email) ? $email : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
