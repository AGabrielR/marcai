<script setup>
import { Head, router } from '@inertiajs/vue3'

defineProps({
    tenant: { type: Object, required: true },
    user: { type: Object, required: true },
    centralUrl: { type: String, default: '/' },
})

function logout() {
    router.post('/logout')
}
</script>

<template>
    <Head title="Painel de outro acesso" />

    <div class="theme-static min-h-screen bg-zinc-900 flex items-center justify-center px-5 py-12">
        <div class="w-full max-w-md text-center">
            <div class="w-16 h-16 rounded-2xl bg-amber-500/15 text-amber-400 flex items-center justify-center mx-auto mb-6">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.4 17.5A2 2 0 0 0 4.1 20.5h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                </svg>
            </div>

            <h1 class="text-2xl font-bold text-white">Este painel não é o seu</h1>

            <p class="text-sm text-zinc-500 mt-3 leading-relaxed">
                Você está conectado como <span class="font-semibold text-zinc-200">{{ user.name }}</span>
                ({{ user.role }}), e este é o painel de <span class="font-semibold text-zinc-200">{{ tenant.name }}</span>.
                Cada agenda tem o próprio acesso.
            </p>

            <div class="mt-8 space-y-3">
                <a
                    :href="centralUrl"
                    class="block w-full px-5 py-3 rounded-2xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold transition-colors"
                >
                    Voltar para a minha área
                </a>

                <a
                    href="/"
                    class="block w-full px-5 py-3 rounded-2xl bg-white/5 hover:bg-white/10 text-zinc-300 text-sm font-semibold transition-colors"
                >
                    Ver a página pública de {{ tenant.name }}
                </a>

                <button
                    type="button"
                    @click="logout"
                    class="block w-full px-5 py-3 rounded-2xl border border-white/15 text-zinc-300 hover:text-white hover:bg-white/5 text-sm font-semibold transition-colors"
                >
                    Sair desta conta e entrar com outra
                </button>
            </div>
        </div>
    </div>
</template>
