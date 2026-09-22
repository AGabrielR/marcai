<script setup>
import { computed } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'

const props = defineProps({
    appointment: { type: Object, required: true },
    canReview: { type: Boolean, default: false },
})

const page = usePage()
const isOrder = computed(() => page.props.tenant?.sells_products === true)
const items = computed(() => props.appointment.items || [])

const weekdayNames = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado']
const monthNames = [
    'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
    'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
]

const longDate = computed(() => {
    const [year, month, day] = props.appointment.scheduled_date.split('-')
    const weekday = new Date(Number(year), Number(month) - 1, Number(day)).getDay()

    const label = `${weekdayNames[weekday]}, ${day} de ${monthNames[Number(month) - 1]}`

    return label.charAt(0).toUpperCase() + label.slice(1)
})

function formatPrice(value) {
    if (value === null || value === undefined || value === '') {
        return 'Sob consulta'
    }

    return Number(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
}
</script>

<template>
    <Head title="Agendamento confirmado" />

    <PublicLayout>
        <div class="pt-12 pb-4 text-center">
            <div
                class="w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-6"
                :style="{ backgroundColor: 'var(--brand)' }"
            >
                <svg class="w-10 h-10 text-white" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                </svg>
            </div>

            <h1 class="text-2xl font-bold text-zinc-900">Tudo certo!</h1>
            <p class="text-sm text-zinc-400 mt-1.5 px-6">
                {{ isOrder ? 'Seu pedido foi registrado.' : 'Seu horário está reservado.' }}
                Guarde o código abaixo para acompanhar.
            </p>
        </div>

        <div class="rounded-3xl bg-zinc-50 overflow-hidden mt-6">
            <div class="px-6 py-5 text-center" :style="{ backgroundColor: 'var(--brand-dark)' }">
                <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-white/50">Código</p>
                <p class="text-2xl font-bold text-white font-mono tracking-[0.2em] mt-1">{{ appointment.code }}</p>
            </div>

            <dl class="px-6 py-5 space-y-4">
                <div v-if="isOrder && items.length" class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Itens</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">
                        <span v-for="item in items" :key="item.id" class="block">
                            {{ item.quantity }}x {{ item.name }}
                        </span>
                    </dd>
                </div>
                <div v-else class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Serviço</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ appointment.service?.name }}</dd>
                </div>

                <div v-if="appointment.fulfillment" class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Como receber</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">
                        {{ appointment.fulfillment.label }}
                        <span v-if="appointment.delivery_address" class="block text-xs font-normal text-zinc-400">
                            {{ appointment.delivery_address }}
                        </span>
                    </dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Quando</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ longDate }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">{{ isOrder ? 'Janela' : 'Horário' }}</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ appointment.start_time }} às {{ appointment.end_time }}</dd>
                </div>
                <div v-if="appointment.professional" class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Com</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ appointment.professional.name }}</dd>
                </div>
                <div v-if="appointment.location && !appointment.delivery_address" class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Onde</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">
                        {{ appointment.location.name }}
                        <span v-if="appointment.location.address" class="block text-xs font-normal text-zinc-400">
                            {{ appointment.location.address }}
                        </span>
                        <span v-if="appointment.location.reference" class="block text-xs font-normal text-zinc-400">
                            {{ appointment.location.reference }}
                        </span>
                    </dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Valor</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ formatPrice(appointment.price) }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Situação</dt>
                    <dd class="text-sm font-semibold brand-text text-right">{{ appointment.status.label }}</dd>
                </div>
            </dl>
        </div>

        <Link
            v-if="canReview"
            :href="`/avaliacao/${appointment.code}`"
            class="block w-full text-center mt-6 py-4 rounded-2xl text-white text-[15px] font-bold active:opacity-80 transition-opacity"
            :style="{ backgroundColor: 'var(--brand)' }"
        >
            Avaliar em 1 minuto
        </Link>

        <Link
            href="/"
            class="block w-full text-center mt-3 py-4 rounded-2xl bg-zinc-100 text-zinc-600 text-[15px] font-bold active:bg-zinc-200 transition-colors"
        >
            {{ isOrder ? 'Fazer outro pedido' : 'Agendar outro horário' }}
        </Link>
    </PublicLayout>
</template>
