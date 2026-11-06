<script setup>
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import GuideArticle from '@/Components/Guide/GuideArticle.vue'
import { ownerGuide } from '@/guides/owner'
import { pick } from '@/guides/render'

const props = defineProps({
    mode: { type: String, required: true },
})

const key = computed(() => (props.mode === 'pedidos' ? 'p' : 's'))
const modes = [
    { value: 'servicos', label: 'Agendamentos', hint: 'Para quem atende com hora marcada' },
    { value: 'pedidos', label: 'Pedidos e encomendas', hint: 'Para quem vende sob encomenda' },
]
</script>

<template>
    <Head :title="mode === 'pedidos' ? 'Guia para pedidos e encomendas' : 'Guia para agendamentos'" />

    <div class="min-h-screen bg-zinc-50">
        <header class="glass sticky top-0 z-30 border-b border-zinc-200/60 print:hidden">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 h-14 flex items-center gap-3">
                <Link href="/" class="flex items-center gap-2.5 min-w-0">
                    <img src="/brand/marcai-mark.svg" alt="" class="w-8 h-8 rounded-lg shrink-0" />
                    <span class="font-bold text-zinc-900">Marcaí</span>
                    <span class="text-zinc-400 hidden min-[380px]:inline">·</span>
                    <span class="text-sm font-semibold text-zinc-500 hidden min-[380px]:inline">Guia</span>
                </Link>
                <Link href="/#planos" class="ml-auto px-3 py-1.5 rounded-lg text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 transition-colors">
                    Ver os planos
                </Link>
            </div>
        </header>

        <main class="max-w-6xl mx-auto px-4 sm:px-6 py-8 sm:py-12">
            <div class="max-w-3xl mb-8">
                <h1 class="text-3xl sm:text-4xl font-bold text-zinc-900 leading-tight">{{ ownerGuide.title }}</h1>
                <p class="text-zinc-600 mt-3 leading-relaxed">{{ pick(ownerGuide.intro, key) }}</p>

                <nav class="mt-6 grid gap-2 sm:grid-cols-2 print:hidden" aria-label="Tipo de negócio">
                    <Link
                        v-for="item in modes"
                        :key="item.value"
                        :href="`/guia/${item.value}`"
                        :aria-current="mode === item.value ? 'page' : undefined"
                        class="rounded-xl border px-4 py-3 transition-colors"
                        :class="mode === item.value ? 'bg-teal-600 border-teal-600 text-white' : 'bg-white border-zinc-300 text-zinc-700 hover:border-zinc-400'"
                        data-guide-mode
                    >
                        <span class="block text-sm font-semibold">{{ item.label }}</span>
                        <span class="block text-xs mt-0.5" :class="mode === item.value ? 'text-teal-50' : 'text-zinc-500'">{{ item.hint }}</span>
                    </Link>
                </nav>
            </div>

            <GuideArticle :key="mode" :guide="ownerGuide" :mode="key" />

            <section class="surface mt-12 p-6 sm:p-8 text-center print:hidden">
                <h2 class="text-xl sm:text-2xl font-bold text-zinc-900">Quer ver com o nome do seu negócio?</h2>
                <p class="text-zinc-600 mt-2 max-w-xl mx-auto">Monte a sua página de exemplo em um minuto, sem cartão e sem compromisso. O primeiro mês é grátis.</p>
                <div class="mt-5 flex flex-col sm:flex-row gap-2 justify-center">
                    <Link href="/pagina-gratis" class="px-5 py-3 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white transition-colors">Montar minha página grátis</Link>
                    <Link href="/#planos" class="px-5 py-3 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 transition-colors">Ver os planos</Link>
                </div>
            </section>
        </main>

        <footer class="border-t border-zinc-200 print:hidden">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 py-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-zinc-500">
                <span>Marcaí</span>
                <Link href="/termos" class="sm:ml-auto hover:text-zinc-700">Termos de uso</Link>
                <Link href="/privacidade" class="hover:text-zinc-700">Privacidade</Link>
            </div>
        </footer>
    </div>
</template>
