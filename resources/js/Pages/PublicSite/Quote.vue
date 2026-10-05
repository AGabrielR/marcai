<script setup>
import { computed, ref } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import { formatMoney } from '@/format'

const props = defineProps({
    quote: { type: Object, required: true },
    calendar: { type: Array, default: () => [] },
})

const weekdayInitials = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S']
const weekdayNames = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']
const monthNames = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro']

const picking = ref(false)
const date = ref('')
const slots = ref([])
const loading = ref(false)
const copied = ref(false)

const form = useForm({ scheduled_date: '', start_time: '' })

const answered = computed(() => props.quote.price !== null)
const statusTone = computed(() => ({
    1: 'bg-amber-100 text-amber-800',
    2: 'bg-blue-100 text-blue-800',
    3: 'bg-green-100 text-green-800',
    4: 'bg-zinc-100 text-zinc-700',
}[props.quote.status] || 'bg-zinc-100 text-zinc-700'))

const months = computed(() => {
    const groups = []

    for (const day of props.calendar) {
        const key = day.date.slice(0, 7)
        let group = groups.find((item) => item.key === key)

        if (!group) {
            const [year, month] = key.split('-')
            group = { key, label: `${monthNames[Number(month) - 1]} ${year}`, lead: day.weekday, days: [] }
            groups.push(group)
        }

        group.days.push(day)
    }

    return groups
})

const availableSlots = computed(() => slots.value.filter((slot) => slot.available))

function longDate(value) {
    const day = props.calendar.find((item) => item.date === value)
    const [, month, number] = value.split('-')

    return `${weekdayNames[day ? day.weekday : 0]}, ${number} de ${monthNames[Number(month) - 1].toLowerCase()}`
}

async function chooseDate(day) {
    date.value = day.date
    form.scheduled_date = day.date
    form.start_time = ''
    loading.value = true

    try {
        const response = await fetch(`/orcamento/${props.quote.code}/disponibilidade?date=${day.date}`, { headers: { Accept: 'application/json' } })
        const data = await response.json()
        slots.value = data.slots || []
    } catch {
        slots.value = []
    } finally {
        loading.value = false
    }
}

function submit() {
    form.post(`/orcamento/${props.quote.code}/agendar`, {
        preserveScroll: true,
        onSuccess: () => {
            picking.value = false
            date.value = ''
            slots.value = []
        },
    })
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(window.location.href)
        copied.value = true
    } catch {
        copied.value = false
    }
}
</script>

<template>
    <Head title="Seu pedido de orçamento" />

    <PublicLayout>
        <div class="pt-6 pb-6 space-y-6" data-quote-page>
            <div>
                <span class="inline-block px-3 py-1 rounded-full text-xs font-bold" :class="statusTone">{{ quote.status_label }}</span>
                <h1 class="mt-3 text-2xl font-bold text-zinc-900 break-words">
                    <template v-if="quote.status === 1">{{ quote.first_name }}, recebemos o seu pedido</template>
                    <template v-else-if="quote.status === 4">{{ quote.first_name }}, sobre o seu pedido</template>
                    <template v-else-if="quote.status === 3">{{ quote.first_name }}, seu horário está marcado</template>
                    <template v-else>{{ quote.first_name }}, o seu orçamento chegou</template>
                </h1>
                <p class="text-sm text-zinc-500 mt-1 break-words">{{ quote.service }}<span v-if="quote.professional"> · com {{ quote.professional }}</span></p>
            </div>

            <div v-if="quote.status === 1" class="rounded-3xl bg-zinc-50 px-5 py-4 space-y-3">
                <p class="text-sm text-zinc-700 leading-relaxed">Assim que o valor estiver pronto, você recebe o aviso no WhatsApp e ele aparece nesta página.</p>
                <button type="button" @click="copyLink" class="px-4 py-2.5 rounded-full bg-zinc-200 text-sm font-semibold text-zinc-800">
                    {{ copied ? 'Link copiado!' : 'Copiar o link desta página' }}
                </button>
            </div>

            <div v-if="answered" class="rounded-3xl bg-zinc-50 p-4 space-y-3" data-quote-answer>
                <div class="grid grid-cols-3 gap-2">
                    <div class="rounded-2xl bg-white px-3 py-2.5">
                        <p class="text-xs text-zinc-500">Valor</p>
                        <p class="text-base min-[360px]:text-lg font-bold text-zinc-900">{{ formatMoney(quote.price) }}</p>
                    </div>
                    <div class="rounded-2xl bg-white px-3 py-2.5">
                        <p class="text-xs text-zinc-500">Cada sessão</p>
                        <p class="text-base min-[360px]:text-lg font-bold text-zinc-900">{{ quote.duration_label }}</p>
                    </div>
                    <div class="rounded-2xl bg-white px-3 py-2.5">
                        <p class="text-xs text-zinc-500">Sessões</p>
                        <p class="text-base min-[360px]:text-lg font-bold text-zinc-900">{{ quote.sessions }}</p>
                    </div>
                </div>
                <p v-if="quote.valid_until && quote.status === 2" class="text-xs text-zinc-500">Orçamento válido até {{ quote.valid_until }}.</p>
            </div>

            <div v-if="quote.reply" class="rounded-3xl bg-zinc-50 px-5 py-4">
                <p class="text-xs font-bold text-zinc-500">Recado do estúdio</p>
                <p class="text-sm text-zinc-700 mt-1 whitespace-pre-line break-words">{{ quote.reply }}</p>
            </div>

            <div v-if="quote.appointments.length" class="space-y-2">
                <p class="text-xs font-bold uppercase tracking-wider text-zinc-400">Horários marcados</p>
                <Link
                    v-for="item in quote.appointments"
                    :key="item.code"
                    :href="`/agendamento/${item.code}`"
                    class="flex items-center justify-between gap-3 rounded-3xl bg-zinc-50 px-5 py-4"
                >
                    <span class="text-sm font-semibold text-zinc-900 break-words">{{ item.when }}</span>
                    <svg class="w-5 h-5 text-zinc-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg>
                </Link>
            </div>

            <p v-if="quote.expired" class="rounded-3xl bg-amber-50 px-5 py-4 text-sm text-amber-800">
                Este orçamento venceu em {{ quote.valid_until }}. Chame o estúdio para combinar de novo.
            </p>

            <section v-if="picking && quote.bookable" class="space-y-6" data-quote-calendar>
                <div v-for="month in months" :key="month.key">
                    <p class="text-xs font-bold uppercase tracking-wider text-zinc-400 mb-3">{{ month.label }}</p>
                    <div class="grid grid-cols-7 gap-y-2 text-center">
                        <span v-for="(initial, index) in weekdayInitials" :key="index" class="text-[11px] font-semibold text-zinc-300 pb-1">{{ initial }}</span>
                        <span v-for="blank in month.lead" :key="`blank-${blank}`" />
                        <button
                            v-for="day in month.days"
                            :key="day.date"
                            type="button"
                            @click="chooseDate(day)"
                            :disabled="day.available_count === 0"
                            class="mx-auto w-10 h-10 rounded-full text-sm font-semibold transition-colors disabled:text-zinc-300"
                            :class="day.date === date ? '' : 'text-zinc-700 enabled:active:bg-zinc-100'"
                            :style="day.date === date ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        >
                            {{ day.day }}
                        </button>
                    </div>
                </div>
                <p class="text-xs text-zinc-500">Só aparecem os dias em que cabem {{ quote.duration_label }} seguidas.</p>

                <div v-if="date" class="space-y-2.5">
                    <p class="text-sm font-bold text-zinc-900">{{ longDate(date) }}</p>
                    <p v-if="loading" class="text-sm text-zinc-400 py-4">Carregando horários...</p>
                    <template v-else-if="availableSlots.length">
                        <button
                            v-for="slot in availableSlots"
                            :key="slot.time"
                            type="button"
                            @click="form.start_time = slot.time"
                            class="w-full min-h-[52px] rounded-2xl px-5 text-left text-[15px] font-semibold"
                            :class="form.start_time === slot.time ? '' : 'bg-zinc-50 text-zinc-800'"
                            :style="form.start_time === slot.time ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        >
                            {{ slot.time }} às {{ slot.end_time }}
                        </button>
                    </template>
                    <p v-else class="text-sm text-zinc-500">Sem horário livre neste dia. Escolha outro.</p>
                </div>

                <p v-if="form.errors.start_time" class="text-sm text-red-600">{{ form.errors.start_time }}</p>
                <p v-if="form.errors.scheduled_date" class="text-sm text-red-600">{{ form.errors.scheduled_date }}</p>
            </section>

            <div class="space-y-2">
                <p class="text-xs font-bold uppercase tracking-wider text-zinc-400">O que você pediu</p>
                <p class="text-sm text-zinc-700 whitespace-pre-line break-words">{{ quote.description }}</p>
                <p v-if="quote.details.length" class="text-sm text-zinc-500 break-words">{{ quote.details.map((item) => item.value).join(' · ') }}</p>
                <div v-if="quote.images.length" class="grid grid-cols-4 gap-2 pt-1">
                    <a v-for="image in quote.images" :key="image.id" :href="image.url" target="_blank" rel="noopener" class="aspect-square rounded-2xl overflow-hidden bg-zinc-100">
                        <img :src="image.url" :alt="image.name" class="w-full h-full object-cover" loading="lazy" />
                    </a>
                </div>
            </div>
        </div>

        <template #footer>
            <div v-if="quote.bookable || quote.contact_url" class="sticky bottom-0 glass px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] space-y-2">
                <button
                    v-if="quote.bookable && !picking"
                    type="button"
                    @click="picking = true"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold active:opacity-80"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                    data-quote-pick
                >
                    {{ quote.appointments.length ? 'Marcar a próxima sessão' : 'Escolher o horário' }}
                </button>
                <button
                    v-else-if="quote.bookable"
                    type="button"
                    @click="submit"
                    :disabled="!form.start_time || form.processing"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold active:opacity-80 disabled:opacity-40"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                    data-quote-book
                >
                    {{ form.start_time ? `Marcar ${longDate(date).toLowerCase()}, às ${form.start_time}` : 'Escolha o dia e o horário' }}
                </button>
                <a
                    v-if="quote.contact_url"
                    :href="quote.contact_url"
                    target="_blank"
                    rel="noopener"
                    class="block w-full py-3 rounded-2xl bg-zinc-100 text-center text-sm font-semibold text-zinc-700"
                >
                    Tirar uma dúvida no WhatsApp
                </a>
            </div>
        </template>
    </PublicLayout>
</template>
