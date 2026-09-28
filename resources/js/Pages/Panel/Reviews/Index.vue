<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { ref, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EnpsCard from '@/Components/EnpsCard.vue'
import ScoreSelector from '@/Components/ScoreSelector.vue'
import EmptyState from '@/Components/EmptyState.vue'
import InputError from '@/Components/InputError.vue'

const props = defineProps({
    reviews: { type: Array, default: () => [] },
    summary: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    authors: { type: Array, default: () => [] },
})

const author = ref(props.filters.author || '')
const showForm = ref(false)

watch(author, (value) => {
    router.get('/painel/avaliacoes', { author: value || undefined }, { preserveState: true, replace: true })
})

const form = useForm({
    score: null,
    ease_score: null,
    system_score: null,
    features_score: null,
    comment: '',
})

function submit() {
    form.post('/painel/avaliacoes', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
            showForm.value = false
        },
    })
}

function destroy(review) {
    if (!confirm('Remover esta avaliação?')) {
        return
    }

    router.delete(`/painel/avaliacoes/${review.id}`, { preserveScroll: true })
}

const toneClasses = {
    promotor: 'bg-green-100 text-green-700',
    neutro: 'bg-amber-100 text-amber-700',
    detrator: 'bg-red-100 text-red-600',
}
</script>

<template>
    <Head title="Avaliações" />

    <PanelLayout title="Avaliações" subtitle="O que seus clientes e você acham do sistema">
        <template #actions>
            <button
                type="button"
                @click="showForm = !showForm"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">{{ showForm ? 'Fechar' : 'Avaliar o sistema' }}</span>
                <span class="sm:hidden">{{ showForm ? 'Fechar' : 'Avaliar' }}</span>
            </button>
        </template>

        <div class="grid gap-4 lg:grid-cols-2 mb-6">
            <EnpsCard title="Quem agendou com você" :summary="summary.customers" :aspects="summary.customers.aspects" />
            <EnpsCard title="Suas avaliações" :summary="summary.own" :aspects="summary.own.aspects" />
        </div>

        <form v-if="showForm" @submit.prevent="submit" class="surface p-5 sm:p-6 mb-6 space-y-5">
            <div>
                <h2 class="text-sm font-bold text-zinc-800">Como está sendo usar o sistema?</h2>
                <p class="text-xs text-zinc-500 mt-1">Sua resposta ajuda a priorizar o que melhorar.</p>
            </div>

            <ScoreSelector
                v-model="form.score"
                label="O quanto você recomendaria este sistema para outro negócio?"
            />
            <InputError :message="form.errors.score" />

            <div class="grid gap-5 sm:grid-cols-3">
                <ScoreSelector v-model="form.ease_score" label="Praticidade" />
                <ScoreSelector v-model="form.system_score" label="Sistema" />
                <ScoreSelector v-model="form.features_score" label="Funcionalidades" />
            </div>

            <div>
                <p class="text-sm font-semibold text-zinc-700 mb-1.5">Comentário</p>
                <textarea
                    v-model="form.comment"
                    rows="3"
                    placeholder="O que funciona bem? O que falta?"
                    class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                />
                <InputError :message="form.errors.comment" />
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
            >
                {{ form.processing ? 'Enviando...' : 'Enviar avaliação' }}
            </button>
        </form>

        <HorizontalScroll class="mb-5 w-fit max-w-full" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
            <button
                type="button"
                @click="author = ''"
                class="px-4 py-2 text-sm font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                :class="author === '' ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
            >
                Todas
            </button>
            <button
                v-for="option in authors"
                :key="option.value"
                type="button"
                @click="author = String(option.value)"
                class="px-4 py-2 text-sm font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                :class="author === String(option.value) ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
            >
                {{ option.label }}
            </button>
        </HorizontalScroll>

        <div v-if="reviews.length" class="space-y-2.5">
            <div
                v-for="review in reviews"
                :key="review.id"
                class="surface-row px-4 sm:px-5 py-4"
            >
                <div class="flex items-start gap-3 sm:gap-4">
                    <div
                        class="w-11 h-11 rounded-xl flex items-center justify-center font-bold shrink-0 text-sm"
                        :class="toneClasses[review.classification]"
                    >
                        {{ review.score }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <p class="font-semibold text-zinc-800 text-sm break-words">{{ review.author_name || 'Anônimo' }}</p>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-zinc-100 text-zinc-500">
                                {{ review.author.label }}
                            </span>
                            <span class="text-xs text-zinc-400">{{ review.created_at }}</span>
                        </div>
                        <p v-if="review.comment" class="text-sm text-zinc-600 mt-1.5">{{ review.comment }}</p>
                        <p class="text-xs text-zinc-400 mt-1.5">
                            Praticidade {{ review.ease_score ?? '—' }} ·
                            Sistema {{ review.system_score ?? '—' }} ·
                            Funcionalidades {{ review.features_score ?? '—' }}
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="destroy(review)"
                        title="Remover"
                        class="p-2 rounded-lg text-zinc-300 hover:text-red-500 hover:bg-red-50 transition-colors shrink-0"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Nenhuma avaliação ainda"
            description="Quem agendou recebe o convite na tela de confirmação."
        />
    </PanelLayout>
</template>
