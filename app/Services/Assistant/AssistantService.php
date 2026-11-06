<?php

namespace App\Services\Assistant;

use Anthropic\Client;
use App\Models\Appointment;
use App\Models\AssistantMessage;
use App\Models\BusinessHour;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class AssistantService
{
    public const DAILY_LIMIT = 15;

    public const HISTORY = 30;

    public const RETENTION_DAYS = 30;

    public const IMAGE_EDGE = 1568;

    public function __construct(protected AssistantActions $actions) {}

    public function enabled(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function remaining(Tenant $tenant): int
    {
        $start = CarbonImmutable::now($tenant->timezone ?: config('app.timezone'))->startOfDay()->setTimezone(config('app.timezone'));
        $used = AssistantMessage::query()->where('role', 'user')->where('created_at', '>=', $start)->count();

        return max(0, self::DAILY_LIMIT - $used);
    }

    public function conversation(): array
    {
        return AssistantMessage::query()
            ->latest('id')
            ->limit(60)
            ->get()
            ->reverse()
            ->map(fn (AssistantMessage $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'bubbles' => $message->role === 'assistant' ? array_values(array_filter(explode("\n\n", $message->content))) : [$message->content],
                'attachment' => $message->attachment,
                'actions' => $message->actions ?? [],
                'suggestions' => $message->suggestions ?? [],
            ])
            ->values()
            ->all();
    }

    public function guide(Tenant $tenant): array
    {
        $products = $tenant->sellsProducts();
        $examples = $this->exampleServices($tenant);
        $exampleHours = $this->exampleHours($tenant);
        $steps = [];

        if ($examples->isNotEmpty()) {
            $steps[] = [
                'key' => 'examples',
                'label' => 'Trocar '.($examples->count() === 1 ? 'o exemplo' : "os {$examples->count()} exemplos").' da página de demonstração pelos seus',
                'done' => false,
                'prompt' => 'Os '.($products ? 'produtos' : 'serviços').' que estão aí são de exemplo. Quero trocar pelos meus',
            ];
        }

        array_push($steps,
            [
                'key' => 'services',
                'label' => $products ? 'Produtos com preço' : 'Serviços com preço e duração',
                'done' => Service::query()->active()->whereNotIn('id', $examples->pluck('id'))->exists(),
                'prompt' => $products ? 'Vou mandar a foto do meu cardápio com os preços' : 'Vou mandar a foto da minha tabela de preços',
            ],
            [
                'key' => 'hours',
                'label' => ($products ? 'Dias e horários de retirada ou entrega' : 'Dias e horários de atendimento').($exampleHours ? ' (o atual veio da demonstração)' : ''),
                'done' => ! $exampleHours && BusinessHour::query()->exists(),
                'prompt' => $exampleHours ? 'O horário que está aí é de exemplo. Quero colocar o meu' : 'Quero dizer os dias e horários em que atendo',
            ],
            [
                'key' => 'contact',
                'label' => 'Telefone e endereço',
                'done' => filled($tenant->phone),
                'prompt' => 'Quero cadastrar meu telefone e endereço',
            ],
        );

        if (! $products) {
            $steps[] = [
                'key' => 'team',
                'label' => 'Equipe (se não atende sozinho)',
                'done' => Professional::query()->exists(),
                'optional' => true,
                'prompt' => 'Quero cadastrar quem trabalha comigo',
            ];
            $steps[] = [
                'key' => 'rules',
                'label' => 'Regras: intervalo, antecedência e até quando agendar',
                'done' => AssistantMessage::query()->where('role', 'assistant')->whereNotNull('actions')->get(['actions'])
                    ->contains(fn (AssistantMessage $message) => collect($message->actions)->contains(fn (array $action) => $action['type'] === 'rules' && $action['status'] === 'applied')),
                'optional' => true,
                'prompt' => 'Me ajuda a ajustar as regras de agendamento',
            ];
        }

        $steps[] = [
            'key' => 'colors',
            'label' => 'Cores da sua página',
            'done' => filled($tenant->logo_path) || strtoupper((string) $tenant->primary_color) !== '#0D9488',
            'optional' => true,
            'prompt' => 'Quero escolher as cores da minha página',
        ];

        if (! $products) {
            $steps[] = [
                'key' => 'appointments',
                'label' => 'Trazer a agenda que você já tem (foto ou PDF)',
                'done' => Appointment::query()->where('channel', \App\Enums\BookingChannel::Painel)->exists(),
                'optional' => true,
                'prompt' => 'Quero importar a agenda que já tenho',
            ];
        }

        return $steps;
    }

    public function exampleServices(Tenant $tenant): \Illuminate\Support\Collection
    {
        if (! $this->fromProspecting($tenant)) {
            return collect();
        }

        $names = collect(\App\Support\DemoTemplates::all())->flatMap(fn (array $template) => array_column($template['items'], 0))->map(fn ($name) => mb_strtolower($name))->unique();

        return Service::query()->active()->ordered()->get(['id', 'name'])->filter(fn (Service $service) => $names->contains(mb_strtolower($service->name)))->values();
    }

    public function exampleHours(Tenant $tenant): bool
    {
        $prospect = $this->fromProspecting($tenant);

        if (! $prospect || ! in_array($prospect->niche, \App\Support\DemoTemplates::keys(), true)) {
            return false;
        }

        $expected = collect(\App\Support\DemoTemplates::get($prospect->niche)['hours'])
            ->flatMap(fn (array $range) => collect($range[0])->map(fn (int $weekday) => $weekday.' '.$range[1].'-'.$range[2]))
            ->sort()->values()->all();
        $current = BusinessHour::query()->get()->map(fn (BusinessHour $hour) => $hour->weekday->value.' '.substr($hour->opens_at, 0, 5).'-'.substr($hour->closes_at, 0, 5))->sort()->values()->all();

        return $current !== [] && $current === $expected;
    }

    protected function fromProspecting(Tenant $tenant): ?\App\Models\Prospect
    {
        return once(fn () => \App\Models\Prospect::withTrashed()->where('demo_tenant_id', $tenant->id)->first());
    }

    public function send(Tenant $tenant, User $user, ?string $text, ?UploadedFile $file): AssistantMessage
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['text' => 'A Marcaí IA não está disponível agora. Dá para configurar tudo pelo menu.']);
        }

        if ($this->remaining($tenant) === 0) {
            throw ValidationException::withMessages(['text' => 'Você usou as '.self::DAILY_LIMIT.' mensagens de hoje. Amanhã tem mais, e dá para continuar pelo menu.']);
        }

        $kind = $file ? ($file->getMimeType() === 'application/pdf' ? 'pdf' : 'foto') : null;
        $history = $this->history();

        $question = AssistantMessage::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'user',
            'content' => filled($text) ? trim($text) : ($kind === 'pdf' ? 'Mandei um PDF.' : 'Mandei uma foto.'),
            'attachment' => $kind,
        ]);

        $model = $file ? config('services.anthropic.image_model') : config('services.anthropic.text_model');
        $started = microtime(true);
        $content = array_merge($file ? [$this->attachmentBlock($file, $kind)] : [], [
            ['type' => 'text', 'text' => $this->state($tenant)."\n\nMensagem do dono:\n".$question->content],
        ]);

        try {
            $result = $this->request($model, $this->system($tenant), array_merge($history, [['role' => 'user', 'content' => $content]]), $file ? 'medium' : 'low');
        } catch (Throwable $exception) {
            $question->delete();
            Log::channel('ai')->warning('assistant.failed', [
                'tenant_id' => $tenant->id,
                'model' => $model,
                'attachment' => $kind,
                'ms' => (int) ((microtime(true) - $started) * 1000),
                'error' => class_basename($exception),
            ]);

            throw ValidationException::withMessages(['text' => 'Não consegui responder agora. Tente de novo em alguns minutos; essa mensagem não foi contada.']);
        }

        $json = is_array($result['json'] ?? null) ? $result['json'] : [];
        $bubbles = collect($json['messages'] ?? [])->filter(fn ($bubble) => is_string($bubble) && trim($bubble) !== '')->map(fn ($bubble) => mb_substr(trim(str_replace("\n\n", "\n", $bubble)), 0, 1200))->take(4)->values();
        $actions = $this->actions->normalize($tenant, $json['actions'] ?? []);

        $answer = AssistantMessage::create([
            'tenant_id' => $tenant->id,
            'role' => 'assistant',
            'content' => $bubbles->isEmpty() ? 'Não entendi bem. Pode me dizer de outro jeito?' : $bubbles->implode("\n\n"),
            'actions' => $actions,
            'suggestions' => collect($json['suggestions'] ?? [])->filter(fn ($item) => is_string($item) && trim($item) !== '')->map(fn ($item) => mb_substr(trim($item), 0, 80))->take(4)->values()->all(),
        ]);

        Log::channel('ai')->info('assistant.reply', [
            'tenant_id' => $tenant->id,
            'message_id' => $answer->id,
            'model' => $model,
            'attachment' => $kind,
            'ms' => (int) ((microtime(true) - $started) * 1000),
            'stop_reason' => $result['stop_reason'] ?? null,
            'input_tokens' => $result['input_tokens'] ?? null,
            'output_tokens' => $result['output_tokens'] ?? null,
            'actions' => collect($actions)->pluck('type')->all(),
        ]);

        return $answer;
    }

    public function apply(Tenant $tenant, AssistantMessage $message, int $index, array $data): string
    {
        $action = $this->pendingAction($message, $index);
        $result = $this->actions->apply($tenant, $action['type'], $data);

        if ($action['type'] === 'hours') {
            $data['days'] = array_map(fn (array $day) => $day + ['label' => \App\Enums\Weekday::from((int) $day['weekday'])->label()], $data['days']);
        }

        $this->mark($message, $index, 'applied', $result, $data);
        Log::channel('ai')->info('assistant.applied', ['tenant_id' => $tenant->id, 'message_id' => $message->id, 'type' => $action['type']]);

        return $result;
    }

    public function discard(AssistantMessage $message, int $index): void
    {
        $this->pendingAction($message, $index);
        $this->mark($message, $index, 'discarded', null);
    }

    public function clear(): int
    {
        return AssistantMessage::query()->delete();
    }

    public function purgeOld(): int
    {
        return AssistantMessage::query()->withoutGlobalScope('tenant')
            ->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->delete();
    }

    public function pendingAction(AssistantMessage $message, int $index): array
    {
        $action = $message->actions[$index] ?? null;

        if (! is_array($action) || ($action['status'] ?? null) !== 'pending') {
            throw ValidationException::withMessages(['data' => 'Essa proposta já foi resolvida.']);
        }

        return $action;
    }

    protected function mark(AssistantMessage $message, int $index, string $status, ?string $result, ?array $data = null): void
    {
        $actions = $message->actions;
        $actions[$index]['status'] = $status;
        $actions[$index]['result'] = $result;

        if ($data !== null) {
            $actions[$index]['data'] = $data;
        }

        $message->update(['actions' => $actions]);
    }

    protected function history(): array
    {
        $messages = AssistantMessage::query()->latest('id')->limit(self::HISTORY)->get()->reverse()->values();

        while ($messages->isNotEmpty() && $messages->first()->role !== 'user') {
            $messages->shift();
        }

        return $messages->map(fn (AssistantMessage $message) => [
            'role' => $message->role,
            'content' => $message->role === 'assistant'
                ? $message->content.$this->actionSummary($message->actions ?? [])
                : $message->content.($message->attachment ? "\n[O dono anexou ".($message->attachment === 'pdf' ? 'um PDF' : 'uma foto').' nesta mensagem.]' : ''),
        ])->all();
    }

    protected function actionSummary(array $actions): string
    {
        if ($actions === []) {
            return '';
        }

        $labels = ['pending' => 'aguardando o dono', 'applied' => 'confirmada', 'discarded' => 'descartada'];

        return "\n[Propostas: ".collect($actions)->map(fn (array $action) => $action['type'].' ('.($labels[$action['status'] ?? 'pending'] ?? 'aguardando o dono').($action['result'] ? ': '.$action['result'] : '').')')->implode('; ').']';
    }

    protected function state(Tenant $tenant): string
    {
        $now = CarbonImmutable::now($tenant->timezone ?: config('app.timezone'))->locale('pt_BR');
        $services = Service::query()->active()->ordered()->limit(40)->get();
        $hours = app(\App\Services\BusinessHourService::class)->groupedByWeekday($tenant);
        $team = Professional::query()->limit(20)->pluck('name');
        $examples = $this->exampleServices($tenant);

        $lines = [
            'Estado atual do negócio (não mostre isto ao dono):',
            'Hoje: '.$now->isoFormat('dddd, YYYY-MM-DD HH:mm').'.',
            'Itens cadastrados: '.($services->isEmpty() ? 'nenhum' : $services->map(fn (Service $service) => $service->name.($service->price !== null ? ' R$ '.$service->price : '').($tenant->sellsProducts() ? '' : ' '.($service->slots * $tenant->slot_interval_minutes).' min').($examples->contains('id', $service->id) ? ' [EXEMPLO da demonstração]' : ''))->implode('; ')).'.',
            'Horário: '.(collect($hours)->filter(fn (array $day) => $day['active'])->map(fn (array $day) => $day['label'].' '.collect($day['ranges'])->map(fn ($range) => $range['opens_at'].'-'.$range['closes_at'])->implode(' e '))->implode('; ') ?: 'não cadastrado').($this->exampleHours($tenant) ? ' [EXEMPLO da demonstração, não confirmado pelo dono]' : '').'.',
            'Telefone: '.($tenant->phone ?: 'não cadastrado').'. Endereço: '.($tenant->address ?: 'não cadastrado').'.',
            'Cores: principal '.$tenant->primary_color.', secundária '.$tenant->secondary_color.'.',
        ];

        if (! $tenant->sellsProducts()) {
            $lines[] = 'Equipe: '.($team->isEmpty() ? 'ninguém cadastrado' : $team->implode(', ')).'.';
            $lines[] = "Regras: agenda de {$tenant->slot_interval_minutes} em {$tenant->slot_interval_minutes} min, antecedência mínima de {$tenant->min_notice_minutes} min, agendamento até {$tenant->max_advance_days} dias à frente.";
        }

        $lines[] = 'Mensagens que o dono ainda pode mandar hoje: '.max(0, $this->remaining($tenant) - 1).'.';

        return implode("\n", $lines);
    }

    protected function system(Tenant $tenant): string
    {
        $products = $tenant->sellsProducts();
        $allowed = implode(', ', $this->actions->allowed($tenant));
        $items = $products ? 'produtos (com preço; sem duração)' : 'serviços (com preço e duração)';

        return implode("\n", [
            "Você é a Marcaí IA, o agente de configuração do Marcaí, uma agenda online. Fala com o dono de um pequeno negócio brasileiro ({$tenant->segment}), em português do Brasil, com frases curtas e simples, sem jargão.",
            'Seu trabalho é guiar a primeira configuração, um passo por vez, nesta ordem: '.$items.', horário de atendimento, telefone e endereço'
                .($products ? ', cores da página.' : ', equipe (se ele não atende sozinho), regras de agendamento, cores da página e, por último, importar a agenda que ele já tem.'),
            'Use o estado atual que vem em cada mensagem para saber o que já está pronto e sugerir o próximo passo que falta. Pergunte uma coisa por vez.',
            'Itens e horário marcados como EXEMPLO vieram da página de demonstração que o Marcaí montou na venda: não são do negócio. Comece por eles: pergunte o que ele realmente oferece, proponha cadastrar os itens dele e, numa proposta examples, os nomes dos exemplos para tirar. Para o horário de exemplo, pergunte o horário real e proponha hours.',
            'Você nunca grava nada. Quando tiver informação suficiente, coloque uma proposta em actions; o dono confere, edita e confirma na tela. Nunca diga que salvou ou cadastrou: diga que deixou para ele conferir e confirmar.',
            "Tipos de proposta permitidos: {$allowed}. Não proponha outro tipo.",
            'Use só o que o dono escreveu, mandou na foto ou no PDF. Não invente item, preço, duração, horário, telefone nem pessoa. Se algo estiver ilegível ou faltando, pergunte.',
            'Preço em reais como número (R$ 45,90 vira 45.9); "a partir de" ou "sob consulta" vira nulo. Duração em minutos (1h30 vira 90).',
            'Horário: uma linha por período, dia da semana como número (0 domingo, 1 segunda ... 6 sábado), horas em HH:MM de 24 horas. Almoço vira dois períodos. Uma proposta de horário substitui o horário inteiro: inclua todos os dias em que ele atende.',
            'Regras: slot_interval_minutes é de quantos em quantos minutos a agenda anda (5 a 240), min_notice_minutes é a antecedência mínima para o cliente agendar, max_advance_days é até quantos dias à frente dá para agendar. Explique numa frase antes de propor.',
            'Cores em hexadecimal (#RRGGBB). Se ele mandar o logo ou disser as cores, proponha a principal e, se fizer sentido, a secundária (a do menu, de preferência escura).',
            'Equipe: nome, função e os serviços que cada um faz, pelos nomes já cadastrados.',
            $products ? '' : 'Agenda que ele já tem: leia a foto ou o PDF e proponha só os atendimentos de hoje em diante, com data YYYY-MM-DD (use a data de hoje do estado atual para entender "amanhã", "segunda" ou dia sem ano), hora HH:MM, o serviço pelo nome cadastrado mais parecido, o nome do cliente e o telefone se aparecer (senão nulo). Avise que sem telefone ele precisa completar antes de confirmar. Cadastre os serviços antes de importar a agenda.',
            'Responda em messages com 1 a 3 mensagens curtas (pode separar a explicação da pergunta). Em suggestions, até 4 respostas curtas que o dono pode tocar, na voz dele (ex.: "Atendo só de segunda a sexta").',
            'Se ele pedir algo fora da configuração do negócio, diga em uma frase que aqui você só ajuda a configurar o Marcaí e volte ao próximo passo.',
        ]);
    }

    protected function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'messages' => ['type' => 'array', 'items' => ['type' => 'string']],
                'actions' => ['type' => 'array', 'items' => $this->actions->schema()],
                'suggestions' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['messages', 'actions', 'suggestions'],
            'additionalProperties' => false,
        ];
    }

    protected function attachmentBlock(UploadedFile $file, string $kind): array
    {
        if ($kind === 'pdf') {
            return ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode((string) file_get_contents($file->getRealPath()))]];
        }

        [$mime, $bytes] = $this->shrink($file);

        return ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($bytes)]];
    }

    protected function shrink(UploadedFile $file): array
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $size = @getimagesizefromstring($bytes);

        if (! $size || (max($size[0], $size[1]) <= self::IMAGE_EDGE && strlen($bytes) < 3_500_000)) {
            return [$file->getMimeType(), $bytes];
        }

        $source = @imagecreatefromstring($bytes);

        if (! $source) {
            return [$file->getMimeType(), $bytes];
        }

        $scale = min(1, self::IMAGE_EDGE / max($size[0], $size[1]));
        $resized = imagescale($source, max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale)));
        ob_start();
        imagejpeg($resized ?: $source, null, 85);

        return ['image/jpeg', (string) ob_get_clean()];
    }

    protected function request(string $model, string $system, array $messages, string $effort): array
    {
        $message = (new Client(apiKey: config('services.anthropic.key')))->messages->create(
            model: $model,
            maxTokens: 16000,
            system: $system,
            messages: $messages,
            outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $this->schema()]],
            requestOptions: ['timeout' => 120, 'maxRetries' => 1],
        );

        $json = null;

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = json_decode($block->text, true);
                break;
            }
        }

        return [
            'json' => $json,
            'stop_reason' => is_string($message->stopReason) ? $message->stopReason : $message->stopReason?->value,
            'input_tokens' => $message->usage->inputTokens,
            'output_tokens' => $message->usage->outputTokens,
        ];
    }
}
