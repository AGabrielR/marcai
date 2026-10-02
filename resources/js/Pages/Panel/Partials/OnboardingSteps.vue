<script setup>
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'

const props = defineProps({
    onboarding: { type: Object, required: true },
})

const open = ref(false)
const percent = computed(() => Math.round((props.onboarding.done / props.onboarding.total) * 100))
const next = computed(() => props.onboarding.steps.find((step) => !step.done))

function dismiss() {
    if (!confirm('Esconder os primeiros passos? Dá para fazer tudo depois pelo menu.')) {
        return
    }

    router.post('/painel/primeiros-passos/esconder', {}, { preserveScroll: true })
}

function isExternal(href) {
    return /^https?:\/\//.test(href || '')
}
</script>

<template>
    <section class="surface p-4 sm:p-5 mb-6" data-onboarding>
        <div class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold uppercase tracking-wider brand-text">Primeiros passos</p>
                <h2 class="text-base sm:text-lg font-bold text-zinc-900 mt-0.5">
                    {{ onboarding.done }} de {{ onboarding.total }} prontos
                </h2>
                <p v-if="next" class="text-sm text-zinc-500 mt-0.5 break-words">Próximo: {{ next.label }}</p>
                <template v-if="next?.href && !open">
                    <a v-if="isExternal(next.href)" :href="next.href" target="_blank" rel="noopener" class="inline-flex mt-2 px-3 py-1.5 rounded-lg text-xs font-bold brand-soft">Abrir</a>
                    <Link v-else :href="next.href" class="inline-flex mt-2 px-3 py-1.5 rounded-lg text-xs font-bold brand-soft" data-onboarding-next>Fazer agora</Link>
                </template>
                <p v-else-if="next && !open" class="text-xs text-zinc-400 mt-1 break-words">{{ next.hint }}</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="open = !open" class="px-3 py-2 rounded-xl text-xs font-semibold bg-zinc-100 text-zinc-700 hover:bg-zinc-200">
                    {{ open ? 'Recolher' : 'Ver passos' }}
                </button>
                <button type="button" @click="dismiss" class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                    Esconder
                </button>
            </div>
        </div>

        <div class="h-2 rounded-full bg-zinc-100 mt-4 overflow-hidden">
            <div class="h-full rounded-full transition-all" :style="{ width: `${percent}%`, backgroundColor: 'var(--brand)' }" />
        </div>

        <ol v-if="open" class="mt-4 space-y-2">
            <li v-for="step in onboarding.steps" :key="step.key" class="flex items-start gap-3 surface-quiet px-3 sm:px-4 py-3" :data-step="step.key" :data-done="step.done">
                <span
                    class="w-6 h-6 rounded-full flex items-center justify-center shrink-0 mt-0.5"
                    :class="step.done ? 'brand-solid' : 'bg-zinc-100 text-zinc-400'"
                >
                    <svg v-if="step.done" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold break-words" :class="step.done ? 'text-zinc-400 line-through' : 'text-zinc-800'">{{ step.label }}</p>
                    <p v-if="!step.done" class="text-xs text-zinc-500 mt-0.5 break-words">{{ step.hint }}</p>
                </div>
                <template v-if="!step.done && step.href">
                    <a v-if="isExternal(step.href)" :href="step.href" target="_blank" rel="noopener" class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold brand-soft">Abrir</a>
                    <Link v-else :href="step.href" class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold brand-soft">Fazer</Link>
                </template>
            </li>
        </ol>
    </section>
</template>
