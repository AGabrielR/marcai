<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeys extends Command
{
    protected $signature = 'marcai:vapid';

    protected $description = 'Gera o par de chaves VAPID usado pelas notificações push';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->newLine();
        $this->line('Copie as duas linhas abaixo para o seu .env:');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->newLine();
        $this->warn('A chave privada não pode ser compartilhada nem versionada.');
        $this->warn('Trocar o par invalida todas as inscrições já feitas pelos navegadores.');

        return self::SUCCESS;
    }
}
