<script setup>
import { Head } from '@inertiajs/vue3'

defineProps({
    slug: String,
    centralUrl: String,
})
</script>

<template>
    <Head title="Agenda não encontrada" />

    <div class="theme-static min-h-screen bg-zinc-900 flex items-center justify-center px-5">
        <div class="text-center max-w-md">
            <div class="w-16 h-16 bg-teal-500/10 rounded-2xl flex items-center justify-center mx-auto mb-5">
                <svg class="w-8 h-8 text-teal-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-white">Agenda não encontrada</h1>
            <p class="text-zinc-500 mt-2">
                Nenhum cliente está cadastrado com o endereço <span class="font-semibold text-zinc-200">{{ slug }}</span>.
            </p>
            <a
                :href="centralUrl"
                class="inline-flex items-center gap-2 mt-6 px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-xl transition-colors"
            >
                Ir para a página inicial
            </a>
        </div>
    </div>
</template>
