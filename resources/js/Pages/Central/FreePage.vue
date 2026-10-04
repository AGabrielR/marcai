<script setup>
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import PhoneInput from '@/Components/PhoneInput.vue'
import { currentSource } from '@/funnel'

const props = defineProps({
    niches: { type: Array, default: () => [] },
    result: { type: Object, default: null },
    demoDays: { type: Number, default: 14 },
    seller: { type: Number, default: null },
})

function originFromUrl() {
    try {
        return new URLSearchParams(window.location.search).get('origem') || ''
    } catch {
        return ''
    }
}

const form = useForm({
    niche: '',
    name: '',
    phone: '',
    contact_name: '',
    city: '',
    instagram: '',
    origin: '',
    seller: props.seller,
    website: '',
})

const selectedNiche = computed(() => props.niches.find((niche) => niche.value === form.niche) || null)

function submit() {
    form.origin = currentSource() || originFromUrl()
    form.post('/pagina-gratis', { preserveScroll: true })
}

const inputClass = 'w-full rounded-2xl bg-white/5 border border-white/10 px-4 py-3.5 text-[15px] text-white placeholder-zinc-500 focus:outline-none focus:ring-2 focus:ring-teal-500 transition'
</script>

<template>
    <Head title="Monte sua página grátis" />

    <div class="theme-static min-h-screen bg-zinc-950 overflow-x-clip">
        <header class="max-w-3xl mx-auto px-5 py-6 flex items-center gap-3">
            <Link href="/" class="flex items-center gap-3">
                <img src="/brand/marcai-mark.svg" alt="Marcaí" class="w-10 h-10 rounded-xl" />
                <span class="text-lg font-bold text-white">Marcaí</span>
            </Link>
            <Link href="/#planos" class="ml-auto px-4 py-2.5 rounded-xl border border-white/20 text-sm font-semibold text-white hover:bg-white/10 transition-colors whitespace-nowrap">
                Ver planos
            </Link>
        </header>

        <main class="max-w-3xl mx-auto px-5 pb-20">
            <section v-if="result" class="rounded-3xl bg-white/5 border border-white/10 p-6 sm:p-8" data-free-page-result>
                <template v-if="result.status === 'created'">
                    <p class="text-sm font-semibold uppercase tracking-wider text-teal-400">Pronto</p>
                    <h1 class="text-2xl sm:text-4xl font-bold text-white mt-2 break-words">A página de {{ result.name }} está no ar.</h1>
                    <p class="text-zinc-300 mt-4 leading-relaxed">
                        <template v-if="result.products">
                            Abra, escolha os produtos e faça um pedido de teste: é exatamente o que o seu cliente faria, sem criar conta
                            nem baixar aplicativo. Os produtos, preços e horários são de exemplo.
                        </template>
                        <template v-else>
                            Abra, toque num serviço e faça um agendamento de teste: é exatamente o que o seu cliente faria, sem criar conta
                            nem baixar aplicativo. Os serviços, preços e horários são de exemplo.
                        </template>
                    </p>
                    <a
                        :href="result.url"
                        target="_blank"
                        rel="noopener"
                        class="mt-6 inline-flex items-center justify-center gap-2 w-full sm:w-auto px-6 py-4 bg-teal-600 hover:bg-teal-500 text-white text-base font-bold rounded-2xl transition-colors"
                        data-free-page-open
                    >
                        Abrir minha página
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 5h5v5M19 5l-8 8M10 5H6a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4" />
                        </svg>
                    </a>
                    <p class="text-sm text-zinc-400 mt-5 leading-relaxed">
                        Em instantes alguém do Marcaí te chama no WhatsApp para deixar a página com os seus {{ result.products ? 'produtos' : 'serviços' }} e preços de verdade.
                        Ela fica no ar por {{ demoDays }} dias, sem custo e sem cartão.
                    </p>
                </template>

                <template v-else-if="result.status === 'queued'">
                    <p class="text-sm font-semibold uppercase tracking-wider text-teal-400">Pedido recebido</p>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white mt-2 break-words">Recebemos o pedido de {{ result.name }}.</h1>
                    <p class="text-zinc-300 mt-4 leading-relaxed">
                        As páginas automáticas desta semana acabaram. Alguém do Marcaí te chama no WhatsApp para montar a sua.
                    </p>
                </template>

                <template v-else>
                    <p class="text-sm font-semibold uppercase tracking-wider text-teal-400">Pedido recebido</p>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white mt-2">Já temos o seu contato.</h1>
                    <p class="text-zinc-300 mt-4 leading-relaxed">
                        Alguém do Marcaí te chama no WhatsApp em breve para mostrar a sua página.
                    </p>
                </template>

                <Link href="/#planos" class="mt-6 inline-flex px-4 py-2.5 rounded-xl border border-white/20 text-sm font-semibold text-white hover:bg-white/10 transition-colors">
                    Ver planos e valores
                </Link>
            </section>

            <template v-else>
                <p class="text-teal-400 text-sm font-semibold uppercase tracking-wider">Grátis, em 1 minuto</p>
                <h1 class="text-3xl sm:text-5xl font-bold text-white mt-3 leading-tight">Monte a página do seu negócio</h1>
                <p class="text-zinc-400 mt-4 text-lg leading-relaxed">
                    Seu negócio ganha uma página de agendamento (ou de pedidos) com o próprio nome. Teste à vontade, do jeito
                    que o seu cliente usaria: ela fica no ar por {{ demoDays }} dias, sem custo e sem cartão.
                </p>

                <form @submit.prevent="submit" class="mt-8 space-y-7" data-free-page-form>
                    <div>
                        <p class="text-sm font-semibold text-white mb-3">O que o seu negócio faz?</p>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <button
                                v-for="niche in niches"
                                :key="niche.value"
                                type="button"
                                @click="form.niche = niche.value"
                                class="rounded-2xl border px-4 py-3.5 text-left text-sm font-semibold transition-colors"
                                :class="form.niche === niche.value ? 'bg-teal-600 border-teal-600 text-white' : 'bg-white/5 border-white/10 text-zinc-200 hover:bg-white/10'"
                                :data-niche="niche.value"
                            >
                                {{ niche.label }}
                            </button>
                        </div>
                        <p v-if="form.errors.niche" class="text-sm text-red-400 mt-2">{{ form.errors.niche }}</p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-semibold text-white mb-1.5" for="free-name">Nome do negócio</label>
                            <input id="free-name" v-model="form.name" type="text" maxlength="80" placeholder="Barbearia do Zé" :class="inputClass" />
                            <p v-if="form.errors.name" class="text-sm text-red-400 mt-1.5">{{ form.errors.name }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-white mb-1.5" for="free-phone">Seu WhatsApp</label>
                            <PhoneInput id="free-phone" v-model="form.phone" variant="dark" />
                            <p v-if="form.errors.phone" class="text-sm text-red-400 mt-1.5">{{ form.errors.phone }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-white mb-1.5" for="free-contact">Seu nome <span class="font-normal text-zinc-500">(opcional)</span></label>
                            <input id="free-contact" v-model="form.contact_name" type="text" maxlength="60" placeholder="José" :class="inputClass" />
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-white mb-1.5" for="free-city">Cidade <span class="font-normal text-zinc-500">(opcional)</span></label>
                            <input id="free-city" v-model="form.city" type="text" maxlength="60" placeholder="Campo Grande" :class="inputClass" />
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-white mb-1.5" for="free-instagram">Instagram <span class="font-normal text-zinc-500">(opcional)</span></label>
                            <input id="free-instagram" v-model="form.instagram" type="text" maxlength="60" placeholder="@seunegocio" :class="inputClass" />
                        </div>
                    </div>

                    <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
                        <label for="free-website">Site</label>
                        <input id="free-website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
                    </div>

                    <div>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="w-full sm:w-auto px-8 py-4 bg-teal-600 hover:bg-teal-500 text-white text-base font-bold rounded-2xl transition-colors disabled:opacity-60"
                            data-free-page-submit
                        >
                            {{ form.processing ? 'Montando a página…' : selectedNiche?.products ? 'Montar minha página de pedidos' : 'Montar minha página' }}
                        </button>
                        <p class="text-xs text-zinc-500 mt-3 leading-relaxed max-w-xl">
                            Ao enviar, a equipe do Marcaí pode te chamar no WhatsApp sobre a sua página. Usamos esses dados só para isso.
                            Veja a <Link href="/privacidade" class="underline hover:text-zinc-300">Política de Privacidade</Link>.
                        </p>
                    </div>
                </form>
            </template>
        </main>
    </div>
</template>
