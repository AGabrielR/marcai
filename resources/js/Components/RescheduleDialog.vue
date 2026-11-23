<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { brandStyleFor } from '@/brand'

const props = defineProps({
    appointment: { type: Object, required: true },
    professionals: { type: Array, default: () => [] },
    suggestedDate: { type: String, default: null },
})

const emit = defineEmits(['close', 'saved'])
const page = usePage()
const brandStyle = computed(() => brandStyleFor(page.props.tenant))

const date = ref(props.suggestedDate || props.appointment.scheduled_date)
const time = ref(null)
const professionalId = ref(props.appointment.professional?.id || null)
const slots = ref([])
const loading = ref(false)
const saving = ref(false)
const error = ref(null)

function loadSlots() {
    if (!date.value || !props.appointment.service?.id) {
        slots.value = []

        return
    }

    loading.value = true
    time.value = null

    const params = new URLSearchParams({
        service: props.appointment.service.id,
        date: date.value,
    })

    if (props.appointment.location?.id) {
        params.append('location', props.appointment.location.id)
    }

    if (professionalId.value) {
        params.append('professional', professionalId.value)
    }

    fetch(`/painel/agendamentos/disponibilidade?${params.toString()}`, {
        headers: { Accept: 'application/json' },
    })
        .then((response) => (response.ok ? response.json() : { slots: [] }))
        .then((data) => {
            slots.value = data.slots || []
        })
        .catch(() => {
            slots.value = []
        })
        .finally(() => {
            loading.value = false
        })
}

function submit() {
    if (!time.value || saving.value) {
        return
    }

    saving.value = true
    error.value = null

    router.patch(
        `/painel/agendamentos/${props.appointment.id}/reagendar`,
        {
            scheduled_date: date.value,
            start_time: time.value,
            professional_id: professionalId.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                emit('saved')
                emit('close')
            },
            onError: (errors) => {
                error.value = errors.start_time || errors.scheduled_date || 'Não foi possível remarcar.'
            },
            onFinish: () => {
                saving.value = false
            },
        }
    )
}

watch([date, professionalId], loadSlots)
onMounted(loadSlots)
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pb-5 sm:pb-0" :style="brandStyle" data-reschedule-dialog>
            <div class="absolute inset-0 bg-black/50" @click="emit('close')" />

            <div class="relative surface w-full max-w-lg p-5 sm:p-6 max-h-[85vh] overflow-y-auto">
                <div class="flex items-start justify-between gap-4 mb-5">
                    <div class="min-w-0">
                        <h2 class="text-base font-bold text-zinc-900">Remarcar agendamento</h2>
                        <p class="text-xs text-zinc-500 mt-0.5 break-words">
                            {{ appointment.customer_name }} · {{ appointment.service?.name }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="p-1.5 rounded-lg text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100 transition-colors shrink-0"
                        @click="emit('close')"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 mb-5">
                    <div>
                        <label class="block text-xs font-semibold text-zinc-500 mb-1.5">Nova data</label>
                        <input
                            v-model="date"
                            type="date"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                    </div>

                    <div v-if="professionals.length">
                        <label class="block text-xs font-semibold text-zinc-500 mb-1.5">Profissional</label>
                        <select
                            v-model="professionalId"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option :value="null">Sem profissional</option>
                            <option v-for="professional in professionals" :key="professional.id" :value="professional.id">
                                {{ professional.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <p class="text-xs font-semibold text-zinc-500 mb-2">Horários livres</p>

                <p v-if="loading" class="text-sm text-zinc-500 py-6 text-center">Carregando horários...</p>

                <p v-else-if="!slots.length" class="text-sm text-zinc-500 py-6 text-center">
                    Nenhum horário nesse dia. Tente outra data.
                </p>

                <p v-else-if="!slots.some((slot) => slot.available)" class="text-sm text-amber-700 py-4 text-center">
                    Nada livre nesse dia{{ slots[0].reason ? ` — ${slots[0].reason.toLowerCase()}` : '' }}. Escolha outra data.
                </p>

                <div v-else class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                    <button
                        v-for="slot in slots"
                        :key="slot.time"
                        type="button"
                        :disabled="!slot.available"
                        :title="slot.reason || ''"
                        @click="time = slot.time"
                        class="px-2 py-2.5 rounded-xl text-sm font-semibold border transition-all disabled:opacity-40 disabled:cursor-not-allowed"
                        :class="time === slot.time
                            ? 'brand-solid'
                            : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                    >
                        {{ slot.time }}
                    </button>
                </div>

                <p v-if="error" class="text-sm text-red-600 mt-4">{{ error }}</p>

                <div class="flex flex-col sm:flex-row gap-3 mt-6">
                    <button
                        type="button"
                        :disabled="!time || saving"
                        @click="submit"
                        class="flex-1 px-5 py-2.5 brand-solid text-sm font-semibold rounded-xl transition-colors disabled:opacity-60"
                    >
                        {{ saving ? 'Remarcando...' : 'Confirmar novo horário' }}
                    </button>
                    <button
                        type="button"
                        class="px-5 py-2.5 rounded-xl border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 transition-colors"
                        @click="emit('close')"
                    >
                        Fechar
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
