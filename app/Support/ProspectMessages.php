<?php

namespace App\Support;

class ProspectMessages
{
    public const KINDS = ['requested', 'first', 'switch', 'tested', 'follow_up'];

    public const CHANNELS = ['any', 'whatsapp', 'instagram'];

    public const MAX_VARIANTS = 60;

    public const OPT_OUT_SENTENCE = 'Se não quiser receber mais mensagens sobre o Marcaí, é só me avisar.';

    public static function defaults(): array
    {
        return [
            ['kind' => 'requested', 'channel' => 'any', 'niche' => null, 'text' => "Oi, {nome}! Aqui é {meu_nome}, do Marcaí. Vi que você montou a página de {negocio} no nosso site: {link}\n\n"
                ."Os {itens}, preços e horários que estão lá são de exemplo. Se quiser, eu deixo com o que você oferece e os seus preços de verdade, e você usa o primeiro mês grátis com os seus clientes.\n\n"
                ."Os planos e valores estão aqui: {planos}\n\n"
                .'Te mostro em 15 minutos?'],

            ['kind' => 'first', 'channel' => 'whatsapp', 'niche' => null, 'text' => "Oi, tudo bem? Aqui é {meu_nome}, do Marcaí, um sistema de {tipo} online para negócios como o seu: {beneficio}, e você recebe o aviso no celular na hora.\n\n"
                ."Para você ver como fica, montei uma página com o nome de {negocio}. É só tocar: {link}\n\n"
                ."O que aparece ali é exemplo: eu ajusto com os seus {itens} e preços. O primeiro mês é grátis.\n\n"
                .'{sair}'],
            ['kind' => 'first', 'channel' => 'whatsapp', 'niche' => null, 'text' => "Oi, tudo bem? Aqui é {meu_nome}. Uma pergunta rápida: hoje o cliente de vocês consegue {exemplo} sozinho, ou tudo passa pelo WhatsApp?\n\n"
                ."Pergunto porque montei uma página com o nome de {negocio} para mostrar como ficaria: {link}\n\n"
                ."Se gostar, deixo com os seus {itens} e preços, e o primeiro mês é grátis.\n\n"
                .'{sair}'],
            ['kind' => 'first', 'channel' => 'whatsapp', 'niche' => null, 'text' => "Oi! Sou {meu_nome}, do Marcaí. Fiz uma {pagina} de exemplo para {negocio}, onde o cliente consegue {exemplo} sozinho, sem precisar te chamar: {link}\n\n"
                ."Faz um teste: é exatamente o que o seu cliente veria. O primeiro mês é grátis.\n\n"
                .'{sair}'],
            ['kind' => 'first', 'channel' => 'instagram', 'niche' => null, 'text' => "Oi! Vi o perfil de vocês aqui no Instagram e montei uma {pagina} com o nome de {negocio}: {link}\n\n"
                ."Com ela, o cliente consegue {exemplo} sozinho, sem esperar resposta no direct, e dá para colocar o link na bio. Os {itens} e preços são de exemplo: eu ajusto com os seus, e o primeiro mês é grátis.\n\n"
                .'Sou {meu_nome}, do Marcaí. {sair}'],
            ['kind' => 'first', 'channel' => 'instagram', 'niche' => null, 'text' => "Oi, tudo bem? Curti o trabalho de vocês aqui no Instagram. Vocês já têm um link na bio para o cliente {exemplo} sozinho?\n\n"
                ."Montei um de exemplo com o nome de {negocio}: {link}\n\n"
                ."Se gostar, deixo com os seus {itens} e preços. O primeiro mês é grátis.\n\n"
                .'{sair}'],

            ['kind' => 'switch', 'channel' => 'any', 'niche' => null, 'text' => "Oi, tudo bem? Aqui é {meu_nome}, do Marcaí, um sistema de {tipo} online.\n\n"
                ."Vi que vocês já usam {sistema}. Montei uma {pagina} com o nome de {negocio} para você comparar: {link}\n\n"
                ."O que muda para você e para o seu cliente:\n{diferenciais}\n\n"
                ."Se fizer sentido, te mostro em 15 minutos e eu mesmo passo os seus {itens} e preços para lá. Pode ser?\n\n"
                .'{sair}'],

            ['kind' => 'tested', 'channel' => 'any', 'niche' => null, 'text' => "Oi! Aqui é {meu_nome}, do Marcaí. Vi que você testou a página de {negocio}: {teste}. O que achou?\n\n"
                ."É assim que o seu cliente faria, sozinho, a qualquer hora do dia.\n\n"
                ."Se quiser, deixo a página com os seus {itens}, preços e horários de verdade hoje mesmo, e você usa o primeiro mês grátis com os seus clientes.\n\n"
                ."Os planos e valores estão aqui: {planos}\n\n"
                .'Te mostro em 15 minutos?'],

            ['kind' => 'follow_up', 'channel' => 'whatsapp', 'niche' => null, 'text' => "Oi! Conseguiu ver a página que montei para {negocio}? {link}\n\n"
                ."Ela fica no ar até {validade}. Se quiser, coloco os seus {itens} e preços de verdade, e o primeiro mês é grátis.\n\n"
                ."Os planos e valores, para você ver com calma: {planos}\n\n"
                .'{sair}'],
            ['kind' => 'follow_up', 'channel' => 'whatsapp', 'niche' => null, 'text' => "Oi! Passando só para lembrar da página de {negocio}: {link}\n\n"
                ."Se agora não for um bom momento, sem problema: ela fica no ar até {validade}. Os planos e valores estão aqui: {planos}\n\n"
                .'{sair}'],
            ['kind' => 'follow_up', 'channel' => 'instagram', 'niche' => null, 'text' => "Oi! Passando para lembrar da página que montei para {negocio}: {link}\n\n"
                ."Se quiserem colocar na bio, deixo com os seus {itens} e preços, e o primeiro mês é grátis. Os planos estão aqui: {planos}\n\n"
                .'{sair}'],
        ];
    }

    public static function forUser(?array $saved): array
    {
        if (! $saved) {
            return self::defaults();
        }

        if (! array_is_list($saved)) {
            return self::fromLegacy($saved);
        }

        return array_values(array_filter(array_map([self::class, 'clean'], $saved)));
    }

    public static function toStore(array $variants): ?array
    {
        $variants = array_values(array_filter(array_map([self::class, 'clean'], $variants)));

        return $variants === self::defaults() || $variants === [] ? null : $variants;
    }

    public static function pick(array $variants, string $kind, string $channel, ?string $niche, int $seed): ?string
    {
        $candidates = collect($variants)
            ->filter(fn (array $variant) => $variant['kind'] === $kind
                && in_array($variant['channel'], ['any', $channel], true)
                && ($variant['niche'] === null || $variant['niche'] === $niche));

        if ($candidates->isEmpty() && $variants !== self::defaults()) {
            return self::pick(self::defaults(), $kind, $channel, $niche, $seed);
        }

        if ($candidates->isEmpty()) {
            return null;
        }

        $score = fn (array $variant) => ($variant['niche'] !== null ? 2 : 0) + ($variant['channel'] !== 'any' ? 1 : 0);
        $best = $candidates->max($score);
        $chosen = $candidates->filter(fn (array $variant) => $score($variant) === $best)->values();

        return $chosen[$seed % $chosen->count()]['text'];
    }

    protected static function clean(mixed $variant): ?array
    {
        if (! is_array($variant)) {
            return null;
        }

        $text = trim(str_replace("\r\n", "\n", (string) ($variant['text'] ?? '')));
        $kind = $variant['kind'] ?? null;

        if ($text === '' || ! in_array($kind, self::KINDS, true)) {
            return null;
        }

        $channel = in_array($variant['channel'] ?? null, self::CHANNELS, true) ? $variant['channel'] : 'any';
        $niche = in_array($variant['niche'] ?? null, DemoTemplates::keys(), true) ? $variant['niche'] : null;

        return ['kind' => $kind, 'channel' => $channel, 'niche' => $niche, 'text' => $text];
    }

    protected static function fromLegacy(array $saved): array
    {
        $custom = collect($saved)
            ->filter(fn ($text, $kind) => in_array($kind, self::KINDS, true) && trim((string) $text) !== '');

        return collect(self::defaults())
            ->reject(fn (array $variant) => $custom->has($variant['kind']))
            ->merge($custom->map(fn ($text, $kind) => ['kind' => $kind, 'channel' => 'any', 'niche' => null, 'text' => trim((string) $text)])->values())
            ->sortBy(fn (array $variant) => array_search($variant['kind'], self::KINDS, true))
            ->values()
            ->all();
    }
}
