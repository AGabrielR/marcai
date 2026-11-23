<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import { formatMoney, formatPrice } from '@/format'
import { WEEKDAYS, scheduleLabel } from '@/clubSchedule'

const props = defineProps({
    form: { type: Object, required: true },
    services: { type: Array, default: () => [] },
})

const page = usePage()
const words = computed(() => page.props.tenant?.labels?.club || {})
const sellsProducts = computed(() => Boolean(page.props.tenant?.sells_products))

const unlimited = computed({
    get: () => !props.form.limited,
    set: (value) => {
        props.form.limited = !value

        if (!value && !props.form.uses_per_cycle) {
            props.form.uses_per_cycle = 4
        }
    },
})

const cycles = [
    { key: 'month', label: 'Por mês' },
    { key: 'week', label: 'Por semana' },
    { key: 'package', label: 'Por pacote' },
]

const cycle = computed(() => (props.form.per_package ? 'package' : props.form.per_week ? 'week' : 'month'))

function setCycle(key) {
    props.form.per_week = key === 'week'
    props.form.per_package = key === 'package'
}

const chosen = computed(() => props.services.filter((service) => props.form.service_ids.includes(service.id)))

const fullPrice = computed(() => {
    if (unlimited.value || !chosen.value.length) {
        return null
    }

    const cheapest = Math.min(...chosen.value.map((service) => Number(service.price || 0)))

    return cheapest * Number(props.form.uses_per_cycle || 0) * (props.form.per_week && !props.form.per_package && !sellsProducts.value ? 4 : 1)
})

const restricted = computed({
    get: () => props.form.restricted,
    set: (value) => {
        props.form.restricted = value

        if (value && !props.form.weekdays.length) {
            props.form.weekdays = [1, 2, 3, 4, 5]
        }
    },
})

const schedule = computed(() => (props.form.restricted ? scheduleLabel(props.form.weekdays, props.form.starts_at, props.form.ends_at) : null))

function toggleDay(day) {
    props.form.weekdays = props.form.weekdays.includes(day)
        ? props.form.weekdays.filter((item) => item !== day)
        : [...props.form.weekdays, day]
}

function toggleService(id) {
    props.form.service_ids = props.form.service_ids.includes(id)
        ? props.form.service_ids.filter((item) => item !== id)
        : [...props.form.service_ids, id]
}
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">O plano</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    {{ words.intro }}
                </p>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome do plano" required />
                        <TextInput v-model="form.name" :placeholder="words.name_placeholder" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Descrição" />
                        <textarea
                            v-model="form.description"
                            rows="2"
                            :placeholder="words.description_placeholder"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div>
                        <InputLabel value="Mensalidade" required />
                        <MoneyInput v-model="form.price" placeholder="120,00" />
                        <InputError :message="form.errors.price" />
                    </div>
                </div>

                <div class="mt-5">
                    <InputLabel value="Quanto o cliente pode usar" required />
                    <div class="grid gap-2.5 sm:grid-cols-2">
                        <button
                            type="button"
                            @click="unlimited = false"
                            class="text-left px-4 py-3 rounded-xl border transition-all"
                            :class="!unlimited ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                        >
                            <span class="block text-sm font-semibold">{{ words.count_option }}</span>
                            <span class="block text-xs opacity-80 mt-0.5">{{ words.count_example }}</span>
                        </button>
                        <button
                            type="button"
                            @click="unlimited = true"
                            class="text-left px-4 py-3 rounded-xl border transition-all"
                            :class="unlimited ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                        >
                            <span class="block text-sm font-semibold">À vontade</span>
                            <span class="block text-xs opacity-80 mt-0.5">{{ words.unlimited_hint }}</span>
                        </button>
                    </div>

                    <div v-if="!unlimited && !sellsProducts" class="mt-4 flex flex-wrap gap-2" data-club-per-week>
                        <button
                            v-for="option in cycles"
                            :key="option.key"
                            type="button"
                            @click="setCycle(option.key)"
                            class="px-3 py-2 rounded-xl border text-sm font-semibold transition-all"
                            :class="cycle === option.key ? 'brand-solid' : 'bg-white border-zinc-300 text-zinc-600 hover:border-zinc-400'"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <p v-if="!unlimited && !sellsProducts && cycle !== 'month'" class="mt-2 text-xs text-zinc-500">
                        {{ cycle === 'week'
                            ? 'Pacote semanal: o mês com 5 semanas tem 5 atendimentos, sem você contar nada.'
                            : 'Pacote fechado: quando os atendimentos acabam, o próximo já entra na renovação, com uma mensalidade nova para cobrar.' }}
                    </p>

                    <div v-if="!unlimited" class="mt-4 max-w-xs">
                        <InputLabel :value="sellsProducts ? words.count_label : { week: 'Vezes por semana', package: 'Atendimentos no pacote', month: words.count_label }[cycle]" required />
                        <NumberInput v-model="form.uses_per_cycle" placeholder="4" :suffix="words.count_suffix" :max-digits="3" />
                    </div>
                    <InputError :message="form.errors.uses_per_cycle" />
                </div>

                <label v-if="sellsProducts" class="mt-5 flex items-start gap-3 cursor-pointer" data-club-delivery>
                    <input v-model="form.includes_delivery" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-zinc-300 brand-text brand-ring" />
                    <span>
                        <span class="block text-sm font-semibold text-zinc-800">Inclui a taxa de entrega</span>
                        <span class="block text-xs text-zinc-500">Pedido com algum item do plano não paga a entrega.</span>
                    </span>
                </label>
            </section>

            <section class="surface p-5 sm:p-6" data-club-schedule>
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Quando o plano vale</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    {{ words.outside }}
                </p>

                <div class="grid gap-2.5 sm:grid-cols-2">
                    <button
                        type="button"
                        @click="restricted = false"
                        class="text-left px-4 py-3 rounded-xl border transition-all"
                        :class="!restricted ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                    >
                        <span class="block text-sm font-semibold">Qualquer dia e horário</span>
                        <span class="block text-xs opacity-80 mt-0.5">Vale sempre que o negócio estiver aberto</span>
                    </button>
                    <button
                        type="button"
                        @click="restricted = true"
                        class="text-left px-4 py-3 rounded-xl border transition-all"
                        :class="restricted ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                    >
                        <span class="block text-sm font-semibold">Só em dias e horários escolhidos</span>
                        <span class="block text-xs opacity-80 mt-0.5">Ex: terça a quinta, das 09:00 às 16:00</span>
                    </button>
                </div>

                <div v-if="restricted" class="mt-5 space-y-5">
                    <div>
                        <InputLabel value="Dias" required />
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="day in WEEKDAYS"
                                :key="day.value"
                                type="button"
                                @click="toggleDay(day.value)"
                                class="w-12 h-10 rounded-xl border text-sm font-semibold transition-all"
                                :class="form.weekdays.includes(day.value) ? 'brand-solid' : 'bg-white border-zinc-300 text-zinc-600 hover:border-zinc-400'"
                            >
                                {{ day.short }}
                            </button>
                        </div>
                        <InputError :message="form.errors.weekdays" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <InputLabel value="A partir de" />
                            <TextInput v-model="form.starts_at" type="time" />
                            <InputError :message="form.errors.starts_at" />
                        </div>
                        <div>
                            <InputLabel value="Até" />
                            <TextInput v-model="form.ends_at" type="time" />
                            <InputError :message="form.errors.ends_at" />
                        </div>
                        <p class="sm:col-span-2 text-xs text-zinc-500">
                            {{ words.time_rule }}
                        </p>
                    </div>
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">{{ words.covered_title }}</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    {{ words.covered_hint }}
                </p>

                <div v-if="services.length" class="grid gap-2 sm:grid-cols-2">
                    <button
                        v-for="service in services"
                        :key="service.id"
                        type="button"
                        @click="toggleService(service.id)"
                        class="flex items-center justify-between gap-3 text-left px-4 py-3 rounded-xl border transition-all"
                        :class="form.service_ids.includes(service.id) ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                    >
                        <span class="text-sm font-semibold break-words min-w-0">{{ service.name }}</span>
                        <span class="text-xs opacity-80 shrink-0">{{ formatPrice(service.price) }}</span>
                    </button>
                </div>
                <p v-else class="text-sm text-zinc-500">{{ words.covered_empty }}</p>
                <InputError :message="form.errors.service_ids" />
            </section>
        </div>

        <div class="space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-4">Situação</h2>
                <StatusToggle v-model="form.active" />
                <p class="text-xs text-zinc-500 mt-3">
                    Plano inativo não aparece para novos clientes. Quem já assina continua com o benefício.
                </p>
            </section>

            <section class="surface-sunken border-0 p-5">
                <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                <p class="text-sm font-bold text-zinc-800 break-words">{{ form.name || 'Nome do plano' }}</p>
                <p class="text-lg font-bold text-zinc-900 mt-1">
                    {{ formatMoney(form.price) }} <span class="text-sm font-medium text-zinc-500">por mês</span>
                </p>
                <p class="text-xs text-zinc-500 mt-1">
                    {{ unlimited ? 'À vontade' : (!sellsProducts && cycle === 'package' ? `Pacote de ${form.uses_per_cycle || 0} atendimentos` : `${form.uses_per_cycle || 0} ${!sellsProducts && cycle === 'week' ? 'vezes por semana' : words.per_month}`) }}
                    <template v-if="sellsProducts && form.includes_delivery"> · entrega inclusa</template>
                    <template v-if="chosen.length"> · {{ chosen.map((item) => item.name).join(', ') }}</template>
                </p>
                <p v-if="schedule" class="text-xs font-semibold brand-text mt-1 break-words">Vale: {{ schedule }}</p>
                <p v-if="fullPrice" class="text-xs text-zinc-600 mt-2">
                    Avulso, sairia a partir de {{ formatMoney(fullPrice) }} {{ form.per_package && !sellsProducts ? 'por pacote' : 'por mês' }}.
                </p>
            </section>
        </div>
    </div>
</template>
