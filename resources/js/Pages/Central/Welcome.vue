<script setup>
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { readableOn } from '@/contrast'

const props = defineProps({
    tenants: { type: Array, default: () => [] },
    contact: { type: Object, default: () => ({}) },
})

const whatsappUrl = computed(() => {
    const message = encodeURIComponent(
        'Olá, Antonio! Vi o Marcaí e quero saber mais sobre o sistema para o meu negócio.'
    )

    return `https://wa.me/${props.contact.phone_digits}?text=${message}`
})

const features = [
    {
        title: 'Seu endereço, sua cara',
        body: 'Cada negócio ganha um endereço próprio, com a sua cor e o seu logotipo. Nada de parecer com os outros.',
        icon: 'M3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18Zm9 9a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    },
    {
        title: 'Seu cliente agenda sozinho',
        body: 'Ele abre o link, escolhe e confirma pelo celular em menos de um minuto. Sem app para instalar, sem criar conta.',
        icon: 'M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z',
    },
    {
        title: 'Aviso antes de cada atendimento',
        body: 'Alguns minutos antes, o painel avisa na tela e com som quem está chegando e o que vai fazer.',
        icon: 'M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0m6 0H9',
    },
    {
        title: 'Confirmação no WhatsApp',
        body: 'Um toque e o WhatsApp abre com a mensagem pronta, do seu próprio número. Sem custo por mensagem.',
        icon: 'M21 11.5a8.4 8.4 0 0 1-12.3 7.4L3 21l2.2-5.6A8.4 8.4 0 1 1 21 11.5Z',
    },
    {
        title: 'Cada pessoa com sua agenda',
        body: 'Cinco barbeiros na mesma loja? Cada um com a própria agenda, sem um esbarrar no horário do outro.',
        icon: 'M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m10-4.13a4 4 0 1 0-8 0 4 4 0 0 0 8 0Z',
    },
    {
        title: 'Números do seu negócio',
        body: 'Atendimentos, cancelamentos e faturamento do dia, da semana e do mês. Sem planilha.',
        icon: 'M4 19h16M7 16V9m5 7V5m5 11v-4',
    },
]

const modes = [
    {
        tag: 'Para quem atende por horário',
        title: 'Barbearia, salão, manicure, personal, estética',
        items: [
            'Serviços com duração própria — combo ocupa dois horários seguidos',
            'Horário de funcionamento por dia, com intervalo de almoço',
            'Pacote recorrente: a mesma pessoa, toda quinta, por 8 semanas',
            'Uma agenda para cada profissional e para cada unidade',
        ],
    },
    {
        tag: 'Para quem vende sob encomenda',
        title: 'Confeitaria, marmita, artesanato, hortifrúti',
        items: [
            'Catálogo com preço e o cliente monta o carrinho',
            'Retirada ou entrega, com taxa e endereço',
            'Janela de entrega com limite de pedidos, não horário travado',
            'Pedido chega no painel com alerta sonoro na hora',
        ],
    },
]
</script>

<template>
    <Head title="Marcaí — agenda e pedidos para o seu negócio" />

    <div class="theme-static min-h-screen bg-zinc-950">
        <header class="max-w-6xl mx-auto px-5 py-6 flex items-center gap-3">
            <img src="/brand/marcai-mark.svg" alt="Marcaí" class="w-10 h-10 rounded-xl" />
            <p class="text-lg font-bold text-white">Marcaí</p>

            <a
                :href="whatsappUrl"
                target="_blank"
                rel="noopener"
                class="ml-auto px-4 sm:px-5 py-2.5 bg-teal-600 hover:bg-teal-500 text-white text-sm font-semibold rounded-xl transition-colors"
            >
                Falar com a gente
            </a>
        </header>

        <section class="max-w-6xl mx-auto px-5 pt-10 sm:pt-16 pb-16">
            <p class="text-teal-400 text-sm font-semibold uppercase tracking-wider mb-4">Agenda e pedidos online</p>

            <h1 class="text-4xl sm:text-6xl font-bold text-white max-w-3xl leading-[1.05]">
                Marca aí que a gente cuida do resto.
            </h1>

            <p class="text-zinc-400 mt-6 max-w-2xl text-lg leading-relaxed">
                Seu cliente abre o link, escolhe e confirma pelo celular. Você vê tudo num painel só —
                com aviso na hora, confirmação no WhatsApp e os números do mês sem planilha nenhuma.
            </p>

            <div class="flex flex-col sm:flex-row gap-3 mt-8">
                <a
                    :href="whatsappUrl"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center justify-center gap-2 px-6 py-4 bg-teal-600 hover:bg-teal-500 text-white text-base font-bold rounded-2xl transition-colors"
                >
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                    </svg>
                    Quero saber mais
                </a>

                <a
                    href="#como-funciona"
                    class="inline-flex items-center justify-center gap-2 px-6 py-4 bg-white/5 hover:bg-white/10 text-white text-base font-bold rounded-2xl border border-white/10 transition-colors"
                >
                    Como funciona
                </a>
            </div>

            <p class="text-zinc-500 text-sm mt-5">
                Falar com <span class="text-zinc-300 font-semibold">{{ contact.name }}</span> ·
                <span class="text-zinc-300 font-semibold">{{ contact.phone }}</span>
            </p>
        </section>

        <section id="como-funciona" class="max-w-6xl mx-auto px-5 pb-16">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="feature in features"
                    :key="feature.title"
                    class="bg-white/5 border border-white/10 rounded-3xl p-6"
                >
                    <div class="w-11 h-11 rounded-2xl bg-teal-600/15 flex items-center justify-center mb-4">
                        <svg class="w-5 h-5 text-teal-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" :d="feature.icon" />
                        </svg>
                    </div>
                    <p class="font-bold text-white">{{ feature.title }}</p>
                    <p class="text-sm text-zinc-400 mt-2 leading-relaxed">{{ feature.body }}</p>
                </div>
            </div>
        </section>

        <section class="max-w-6xl mx-auto px-5 pb-16">
            <div class="grid gap-3 lg:grid-cols-2">
                <div
                    v-for="mode in modes"
                    :key="mode.tag"
                    class="bg-white/5 border border-white/10 rounded-3xl p-7"
                >
                    <p class="text-xs font-semibold uppercase tracking-wider text-teal-400">{{ mode.tag }}</p>
                    <p class="text-xl font-bold text-white mt-2">{{ mode.title }}</p>

                    <ul class="mt-5 space-y-3">
                        <li v-for="item in mode.items" :key="item" class="flex items-start gap-3">
                            <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                            <span class="text-sm text-zinc-300 leading-relaxed">{{ item }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <section v-if="tenants.length" class="max-w-6xl mx-auto px-5 pb-16">
            <p class="text-xs font-semibold uppercase tracking-wider text-zinc-500 mb-4">Quem já usa</p>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <a
                    v-for="tenant in tenants"
                    :key="tenant.slug"
                    :href="tenant.url"
                    class="flex items-center gap-4 bg-white/5 border border-white/10 rounded-2xl px-5 py-4 hover:border-white/25 transition-colors"
                >
                    <div
                        v-if="!tenant.logo_url"
                        class="w-11 h-11 rounded-xl flex items-center justify-center font-bold shrink-0"
                        :style="{ backgroundColor: tenant.primary_color, color: readableOn(tenant.primary_color) }"
                    >
                        {{ tenant.name.charAt(0).toUpperCase() }}
                    </div>
                    <img v-else :src="tenant.logo_url" :alt="tenant.name" class="w-11 h-11 rounded-xl object-cover shrink-0" />

                    <div class="min-w-0">
                        <p class="font-semibold text-white text-sm truncate">{{ tenant.name }}</p>
                        <p class="text-xs text-zinc-500 truncate">{{ tenant.segment || tenant.slug }}</p>
                    </div>
                </a>
            </div>
        </section>

        <section class="max-w-6xl mx-auto px-5 pb-20">
            <div class="rounded-3xl bg-teal-600 px-7 sm:px-12 py-12 text-center">
                <h2 class="text-2xl sm:text-3xl font-bold text-white max-w-2xl mx-auto leading-tight">
                    Quer ver funcionando com a cara do seu negócio?
                </h2>
                <p class="text-white/80 mt-3 max-w-xl mx-auto">
                    Me chama no WhatsApp que eu monto uma demonstração com os seus serviços e te mostro
                    como ficaria o seu endereço.
                </p>

                <a
                    :href="whatsappUrl"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center justify-center gap-2 mt-7 px-7 py-4 bg-white text-teal-700 text-base font-bold rounded-2xl hover:bg-teal-50 transition-colors"
                >
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                    </svg>
                    {{ contact.phone }}
                </a>

                <p class="text-white/70 text-sm mt-4">{{ contact.name }}</p>
            </div>
        </section>

        <footer class="border-t border-white/10">
            <div class="max-w-6xl mx-auto px-5 py-7 flex flex-col sm:flex-row items-center gap-3">
                <p class="text-sm text-zinc-500">Marcaí · {{ contact.name }} · {{ contact.phone }}</p>
                <Link href="/login" class="sm:ml-auto text-sm text-zinc-500 hover:text-zinc-300 transition-colors">
                    Área do administrador
                </Link>
            </div>
        </footer>
    </div>
</template>
