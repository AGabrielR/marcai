<?php

namespace App\Services;

use App\Models\Prospect;
use App\Models\ProspectOptOut;
use App\Models\User;
use App\Support\Phone;

class ProspectOptOutService
{
    public function fingerprint(?string $value): ?string
    {
        return $value === null || $value === '' ? null : hash_hmac('sha256', $value, (string) config('app.key'));
    }

    public function isBlocked(?string $phone, ?string $instagram): bool
    {
        $phone = $this->fingerprint($phone ? Phone::normalize($phone) : null);
        $instagram = $this->fingerprint(Prospect::normalizeInstagram($instagram));

        if (! $phone && ! $instagram) {
            return false;
        }

        return ProspectOptOut::query()
            ->where(function ($query) use ($phone, $instagram) {
                if ($phone) {
                    $query->orWhere('phone_hash', $phone);
                }

                if ($instagram) {
                    $query->orWhere('instagram_hash', $instagram);
                }
            })
            ->exists();
    }

    public function block(Prospect $prospect, ?User $user): void
    {
        $phone = $this->fingerprint($prospect->phone ? Phone::normalize($prospect->phone) : null);
        $instagram = $this->fingerprint(Prospect::normalizeInstagram($prospect->instagram));

        if ((! $phone && ! $instagram) || $this->isBlocked($prospect->phone, $prospect->instagram)) {
            return;
        }

        ProspectOptOut::create(['phone_hash' => $phone, 'instagram_hash' => $instagram, 'user_id' => $user?->id]);
    }

    public function unblock(?string $phone, ?string $instagram): void
    {
        $phone = $this->fingerprint($phone ? Phone::normalize($phone) : null);
        $instagram = $this->fingerprint(Prospect::normalizeInstagram($instagram));

        ProspectOptOut::query()
            ->where(function ($query) use ($phone, $instagram) {
                $query->whereRaw('1 = 0');

                if ($phone) {
                    $query->orWhere('phone_hash', $phone);
                }

                if ($instagram) {
                    $query->orWhere('instagram_hash', $instagram);
                }
            })
            ->delete();
    }
}
