<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { brandStyleFor } from '@/brand'
import { formatDate } from '@/format'

const props = defineProps({
    appointment: { type: Object, required: true },
})

const emit = defineEmits(['close'])
const page = usePage()
const brandStyle = computed(() => brandStyleFor(page.props.tenant))

const date = ref(props.appointment.scheduled_date)
const candidates = ref([])
const selectedId = ref(null)
const keepStatus = ref(false)
const loading = ref(false)
const saving = ref(false)
const error = ref(null)
const done = ref(null)

const selected = computed(() => candidates.value.find((item) => item.id === selectedId.value) || null)
const sameDay = computed(() => date.value === props.appointment.scheduled_date)
const confirmLabel = computed(() => {
    if (!selected.value) {
        return 'Escolha com quem trocar'
    }

    return sameDay.value
        ? `Trocar ${props.appointment.start_time} ⇄ ${selected.value.start_time}`
        : `Trocar ${props.appointment.start_time} de ${formatDate(props.appointment.scheduled_date)} ⇄ ${selected.value.start_time} de ${formatDate(date.value)}`
})

async function loadCandidates() {
    selectedId.value = null
    error.value = null

    if (!date.value) {
        candidates.value = []

        return
    }

    loading.value = true

    try {
        const { data } = await axios.get(`/painel/agendamentos/${props.appointment.id}/troca`, { params: { date: date.value } })

        candidates.value = data.appointments || []
    } catch {
        candidates.value = []
    } finally {
        loading.value = false
    }
}

async function submit() {
    if (!selected.value || saving.value) {
        return
    }

    saving.value = true
    error.value = null

    try {
        const { data } = await axios.patch(`/painel/agendamentos/${props.appointment.id}/trocar`, {
            with: selected.value.id,
            keep_status: keepStatus.value,
        })

        done.value = data.appointments
    } catch (failure) {
        error.value = failure.response?.data?.errors?.with?.[0] || failure.response?.data?.message || 'Não foi possível trocar os horários.'
    } finally {
        saving.value = false
    }
}

function finish() {
    if (done.value) {
        router.reload({ preserveScroll: true })
    }

    emit('close')
}

watch(date, loadCandidates)
onMounted(loadCandidates)
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pb-5 sm:pb-0" :style="brandStyle" data-swap-dialog>
            <div class="absolute inset-0 bg-black/50" @click="finish" />

            <div class="relative surface w-full max-w-lg p-5 sm:p-6 max-h-[85vh] overflow-y-auto">
                <div class="flex items-start justify-between gap-4 mb-5">
                    <div class="min-w-0">
                        <h2 class="text-base font-bold text-zinc-900">{{ done ? 'Horários trocados' : 'Trocar horário' }}</h2>
                        <p v-if="!done" class="text-xs text-zinc-500 mt-0.5 break-words">
                            {{ appointment.customer_name }} · {{ appointment.service?.name }} · {{ appointment.start_time }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="p-1.5 rounded-lg text-zinc-400 hover:text-zinc-700 hover:bg-zinc-100 transition-colors shrink-0"
                        aria-label="Fechar"
                        @click="finish"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                <template v-if="done">
                    <p class="text-sm text-zinc-600 mb-4">Avise as duas pessoas pelo WhatsApp, um toque para cada.</p>

                    <div class="space-y-2.5" data-swap-result>
                        <div v-for="item in done" :key="item.id" class="surface-row px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-zinc-800 break-words">{{ item.customer_name }}</p>
                                <p class="text-xs text-zinc-500">Agora em {{ item.when }}</p>
                            </div>
                            <a
                                v-if="item.whatsapp_url"
                                :href="item.whatsapp_url"
                                target="_blank"
                                rel="noopener"
                                class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold brand-text hover:bg-zinc-50"
                            >
                                Avisar no WhatsApp
                            </a>
                            <span v-else class="text-xs text-zinc-400">Sem telefone</span>
                        </div>
                    </div>

                    <button type="button" class="mt-6 w-full px-5 py-2.5 brand-solid text-sm font-semibold rounded-xl transition-colors" @click="finish">
                        Concluir
                    </button>
                </template>

                <template v-else>
                    <div class="mb-4">
                        <label class="block text-xs font-semibold text-zinc-500 mb-1.5">Trocar com alguém do dia</label>
                        <input
                            v-model="date"
                            type="date"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                    </div>

                    <p v-if="loading" class="text-sm text-zinc-400 py-6 text-center">Carregando atendimentos...</p>

                    <p v-else-if="!candidates.length" class="text-sm text-zinc-500 py-6 text-center" data-swap-empty>
                        Nenhum atendimento para trocar nesse dia. Tente outra data.
                    </p>

                    <div v-else class="space-y-2" data-swap-candidates>
                        <button
                            v-for="item in candidates"
                            :key="item.id"
                            type="button"
                            @click="selectedId = item.id"
                            class="w-full text-left px-4 py-3 rounded-xl border transition-all"
                            :class="selectedId === item.id ? 'brand-solid' : 'bg-white text-zinc-700 border-zinc-300 hover:border-zinc-400'"
                            :aria-pressed="selectedId === item.id"
                        >
                            <span class="block text-sm font-semibold break-words">{{ item.start_time }} · {{ item.customer_name }}</span>
                            <span class="block text-xs break-words opacity-80">{{ item.service }}<template v-if="item.professional"> · {{ item.professional }}</template></span>
                        </button>
                    </div>

                    <label class="flex items-start gap-3 mt-5 cursor-pointer">
                        <input v-model="keepStatus" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-zinc-300 accent-[var(--brand)]" data-swap-keep-status />
                        <span>
                            <span class="block text-sm font-semibold text-zinc-800">Já combinei com as duas pessoas</span>
                            <span class="block text-xs text-zinc-500">Marcado, os dois ficam como estão. Desmarcado, os dois voltam para Pendente até confirmarem.</span>
                        </span>
                    </label>

                    <p v-if="error" class="text-sm text-red-600 mt-4 break-words" data-swap-error>{{ error }}</p>

                    <div class="flex flex-col sm:flex-row gap-3 mt-6">
                        <button
                            type="button"
                            :disabled="!selected || saving"
                            @click="submit"
                            class="flex-1 px-5 py-2.5 brand-solid text-sm font-semibold rounded-xl transition-colors disabled:opacity-60 break-words"
                            data-swap-confirm
                        >
                            {{ saving ? 'Trocando...' : confirmLabel }}
                        </button>
                        <button
                            type="button"
                            class="px-5 py-2.5 rounded-xl border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 transition-colors"
                            @click="finish"
                        >
                            Fechar
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </Teleport>
</template>
