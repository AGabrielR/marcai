<script setup>
import { Head } from '@inertiajs/vue3'

defineProps({
    tenant: Object,
    centralUrl: String,
})
</script>

<template>
    <Head title="Agenda indisponível" />

    <div class="theme-static min-h-screen bg-zinc-900 flex items-center justify-center px-5">
        <div class="text-center max-w-md">
            <div class="w-16 h-16 bg-zinc-700 rounded-2xl flex items-center justify-center mx-auto mb-5">
                <svg class="w-8 h-8 text-zinc-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-white">{{ tenant?.name }} está indisponível</h1>
            <p class="text-zinc-500 mt-2">Esta agenda foi inativada e não está aceitando novos agendamentos.</p>
            <a
                :href="centralUrl"
                class="inline-flex items-center gap-2 mt-6 px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-xl transition-colors"
            >
                Ir para a página inicial
            </a>
        </div>
    </div>
</template>
