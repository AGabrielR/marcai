<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    legal: { type: Object, default: () => ({}) },
})
</script>

<template>
    <div class="theme-static min-h-screen bg-zinc-950">
        <header class="max-w-3xl mx-auto px-5 py-6 flex items-center gap-3">
            <Link href="/" class="flex items-center gap-3">
                <img src="/brand/marcai-mark.svg" alt="Marcaí" class="w-9 h-9 rounded-xl" />
                <span class="text-lg font-bold text-white">Marcaí</span>
            </Link>
        </header>

        <main class="max-w-3xl mx-auto px-5 pb-16">
            <h1 class="text-3xl sm:text-4xl font-bold text-white leading-tight">{{ title }}</h1>
            <p v-if="subtitle" class="text-zinc-500 mt-3 leading-relaxed">{{ subtitle }}</p>
            <p class="text-sm text-zinc-500 mt-4">Última atualização: {{ legal.updated_at }}</p>

            <div class="legal-body mt-10 space-y-8">
                <slot />
            </div>

            <div class="mt-12 rounded-2xl bg-white/5 border border-white/10 p-6">
                <p class="font-bold text-white">Falar sobre este documento</p>
                <p class="text-sm text-zinc-500 mt-2 leading-relaxed">
                    Responsável: <span class="text-zinc-200">{{ legal.entity }}</span>
                    <span v-if="legal.document"> · {{ legal.document }}</span>
                </p>
                <p class="text-sm text-zinc-500 mt-1">
                    WhatsApp: <span class="text-zinc-200">{{ legal.phone }}</span>
                    <span v-if="legal.email"> · E-mail: <span class="text-zinc-200">{{ legal.email }}</span></span>
                </p>
            </div>
        </main>

        <footer class="border-t border-white/10">
            <div class="max-w-3xl mx-auto px-5 py-7 flex flex-col sm:flex-row items-center gap-4">
                <p class="text-sm text-zinc-500">Marcaí</p>
                <div class="sm:ml-auto flex items-center gap-5">
                    <Link href="/termos" class="py-2 text-sm text-zinc-500 hover:text-zinc-300 transition-colors">Termos de Uso</Link>
                    <Link href="/privacidade" class="py-2 text-sm text-zinc-500 hover:text-zinc-300 transition-colors">Privacidade</Link>
                </div>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.legal-body :deep(h2) {
    font-size: 1.25rem;
    font-weight: 700;
    color: #fff;
    margin-bottom: 0.75rem;
}

.legal-body :deep(p) {
    color: #a1a1aa;
    line-height: 1.75;
    margin-bottom: 0.75rem;
}

.legal-body :deep(strong) {
    color: #e4e4e7;
    font-weight: 600;
}

.legal-body :deep(ul) {
    margin: 0.5rem 0 0.75rem 0;
    padding-left: 1.1rem;
    list-style: disc;
}

.legal-body :deep(li) {
    color: #a1a1aa;
    line-height: 1.7;
    margin-bottom: 0.4rem;
}
</style>
