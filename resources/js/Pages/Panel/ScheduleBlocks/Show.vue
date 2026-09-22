<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import RescheduleDialog from '@/Components/RescheduleDialog.vue'

const props = defineProps({
    block: { type: Object, required: true },
    conflicts: { type: Array, default: () => [] },
    professionals: { type: Array, default: () => [] },
})

const target = ref(null)

function formatDate(value) {
    const [year, month, day] = value.split('-')

    return `${day}/${month}/${year}`
}

const period = computed(() =>
    props.block.starts_on === props.block.ends_on
        ? formatDate(props.block.starts_on)
        : `${formatDate(props.block.starts_on)} a ${formatDate(props.block.ends_on)}`
)

const suggestedDate = computed(() => {
    const next = new Date(`${props.block.ends_on}T12:00:00`)

    next.setDate(next.getDate() + 1)

    return next.toISOString().slice(0, 10)
})

const window = computed(() =>
    props.block.all_day ? 'Dia inteiro' : `das ${props.block.starts_at} às ${props.block.ends_at}`
)

function cancel(appointment) {
    if (!confirm(`Cancelar o agendamento de ${appointment.customer_name}?`)) {
        return
    }

    router.patch(
        `/painel/agendamentos/${appointment.id}`,
        { status: 4, notes: appointment.notes },
        { preserveScroll: true }
    )
}

function cancelAll() {
    if (!confirm(`Cancelar os ${props.conflicts.length} agendamentos deste período? Avise cada cliente depois.`)) {
        return
    }

    props.conflicts.forEach((appointment) => {
        router.patch(
            `/painel/agendamentos/${appointment.id}`,
            { status: 4, notes: appointment.notes },
            { preserveScroll: true, preserveState: true }
        )
    })
}
</script>

<template>
    <Head :title="block.reason || 'Período fechado'" />

    <PanelLayout :title="block.reason || 'Período fechado'" :subtitle="`${period} · ${window}`">
        <template #actions>
            <Link
                :href="`/painel/bloqueios/${block.id}/editar`"
                class="px-4 py-2.5 bg-white text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 hover:bg-zinc-50 transition-colors"
            >
                Editar
            </Link>
        </template>

        <div v-if="!conflicts.length" class="surface p-8 text-center">
            <div class="w-14 h-14 rounded-2xl bg-green-50 flex items-center justify-center mx-auto mb-4">
                <svg class="w-7 h-7 text-green-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                </svg>
            </div>
            <p class="text-base font-semibold text-zinc-800">Nada para remarcar</p>
            <p class="text-sm text-zinc-500 mt-1">
                Nenhum agendamento cai neste período, e os horários já sumiram da página pública.
            </p>
            <Link
                href="/painel/bloqueios"
                class="inline-flex items-center gap-2 mt-5 px-5 py-2.5 brand-solid text-white text-sm font-semibold rounded-xl transition-colors"
            >
                Voltar para a lista
            </Link>
        </div>

        <template v-else>
            <div class="surface p-4 sm:p-5 mb-5 flex flex-col sm:flex-row sm:items-center gap-4">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-zinc-800">
                        {{ conflicts.length }} agendamento(s) presos neste período
                    </p>
                    <p class="text-xs text-zinc-500 mt-0.5">
                        Remarque para outro horário ou cancele. Em qualquer um dos dois, mande a mensagem pronta
                        no WhatsApp — o cliente não é avisado sozinho.
                    </p>
                </div>
                <button
                    type="button"
                    @click="cancelAll"
                    class="shrink-0 px-4 py-2.5 rounded-xl border border-zinc-300 text-sm font-semibold text-zinc-600 hover:text-red-600 hover:border-red-300 hover:bg-red-50 transition-colors"
                >
                    Cancelar todos
                </button>
            </div>

            <div class="space-y-2.5">
                <div v-for="appointment in conflicts" :key="appointment.id" class="surface-row px-4 sm:px-5 py-4">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
                        <div class="w-20 shrink-0">
                            <p class="text-sm font-bold text-zinc-700">{{ appointment.start_time }}</p>
                            <p class="text-xs text-zinc-400">{{ formatDate(appointment.scheduled_date) }}</p>
                        </div>

                        <div
                            class="w-1.5 self-stretch min-h-10 rounded-full shrink-0"
                            :style="{ backgroundColor: appointment.service?.color || '#a1a1aa' }"
                        />

                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-zinc-800 truncate">{{ appointment.customer_name }}</p>
                            <p class="text-xs text-zinc-500 mt-0.5">
                                {{ appointment.service?.name }} · {{ appointment.start_time }} às {{ appointment.end_time }}
                            </p>
                            <p class="text-xs text-zinc-400 mt-0.5">
                                {{ appointment.customer_phone }}
                                <span v-if="appointment.professional"> · {{ appointment.professional.name }}</span>
                                <span v-if="appointment.location"> · {{ appointment.location.name }}</span>
                            </p>
                        </div>

                        <div class="flex items-center gap-2 shrink-0 pt-3 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                            <a
                                v-if="appointment.whatsapp_cancel_url"
                                :href="appointment.whatsapp_cancel_url"
                                target="_blank"
                                rel="noopener"
                                title="Avisar no WhatsApp"
                                class="p-2 rounded-lg text-green-600 hover:bg-green-50 transition-colors"
                            >
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                                </svg>
                            </a>
                            <button
                                type="button"
                                @click="target = appointment"
                                class="px-3.5 py-2 rounded-xl brand-solid text-white text-sm font-semibold transition-colors"
                            >
                                Remarcar
                            </button>
                            <button
                                type="button"
                                @click="cancel(appointment)"
                                class="px-3.5 py-2 rounded-xl border border-zinc-300 text-sm font-semibold text-zinc-600 hover:text-red-600 hover:border-red-300 hover:bg-red-50 transition-colors"
                            >
                                Cancelar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <RescheduleDialog
            v-if="target"
            :appointment="target"
            :professionals="professionals"
            :suggested-date="suggestedDate"
            @close="target = null"
        />
    </PanelLayout>
</template>
