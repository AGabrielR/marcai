<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import ScoreSelector from '@/Components/ScoreSelector.vue'

const props = defineProps({
    appointment: { type: Object, required: true },
    alreadySent: { type: Boolean, default: false },
})

const form = useForm({
    score: null,
    ease_score: null,
    system_score: null,
    features_score: null,
    comment: '',
})

function submit() {
    form.post(`/avaliacao/${props.appointment.code}`)
}
</script>

<template>
    <Head title="Avaliar" />

    <PublicLayout>
        <div v-if="alreadySent" class="pt-16 text-center">
            <p class="text-lg font-bold text-zinc-800">Você já avaliou este agendamento</p>
            <p class="text-sm text-zinc-500 mt-1">Obrigado pelo retorno!</p>
            <Link
                href="/"
                class="inline-block mt-6 px-5 py-3 rounded-2xl bg-zinc-100 text-zinc-600 text-sm font-bold"
            >
                Voltar ao início
            </Link>
        </div>

        <form v-else @submit.prevent="submit" class="pt-6 space-y-7 pb-8">
            <div>
                <h1 class="text-xl font-bold text-zinc-900">Como foi agendar?</h1>
                <p class="text-sm text-zinc-500 mt-1">
                    Leva menos de um minuto e é totalmente opcional.
                </p>
            </div>

            <ScoreSelector
                v-model="form.score"
                label="O quanto você recomendaria agendar por aqui?"
            />
            <p v-if="form.errors.score" role="alert" class="text-sm text-red-600">{{ form.errors.score }}</p>

            <div class="space-y-6">
                <ScoreSelector v-model="form.ease_score" label="Praticidade" hint="Foi fácil encontrar e reservar seu horário?" />
                <ScoreSelector v-model="form.system_score" label="O sistema" hint="Carregou rápido, funcionou sem travar?" />
                <ScoreSelector v-model="form.features_score" label="Funcionalidades" hint="Tinha tudo o que você precisava?" />
            </div>

            <div>
                <p class="text-sm font-semibold text-zinc-700 mb-1.5">Quer contar mais alguma coisa?</p>
                <textarea
                    v-model="form.comment"
                    rows="4"
                    placeholder="Opcional"
                    class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition resize-none"
                />
                <p v-if="form.errors.comment" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.comment }}</p>
            </div>

            <div class="space-y-3">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold transition-opacity active:opacity-80 disabled:opacity-40"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                >
                    {{ form.processing ? 'Enviando...' : 'Enviar avaliação' }}
                </button>

                <Link
                    :href="`/agendamento/${appointment.code}`"
                    class="block w-full text-center py-4 rounded-2xl bg-zinc-100 text-zinc-600 text-[15px] font-bold active:bg-zinc-200 transition-colors"
                >
                    Agora não
                </Link>
            </div>
        </form>
    </PublicLayout>
</template>
