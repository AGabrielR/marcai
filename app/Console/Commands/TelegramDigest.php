<?php

namespace App\Console\Commands;

use App\Services\PlatformDigestService;
use Illuminate\Console\Command;

class TelegramDigest extends Command
{
    protected $signature = 'marcai:telegram {--resumo : Print the summary of yesterday} {--alertas : Print the business alerts not sent yet and mark them}';

    protected $description = 'Print the text the host sends to Telegram: the daily summary or the new business alerts';

    public function handle(PlatformDigestService $digest): int
    {
        if ($this->option('resumo')) {
            $this->line($digest->summary());
        }

        if ($this->option('alertas')) {
            foreach ($digest->alerts() as $message) {
                $this->line($message);
            }
        }

        return self::SUCCESS;
    }
}
