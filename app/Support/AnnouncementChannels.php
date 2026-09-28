<?php

namespace App\Support;

class AnnouncementChannels
{
    public static function user(int $tenantId, int $userId): string
    {
        return "tenant.{$tenantId}.user.{$userId}.announcements";
    }
}
