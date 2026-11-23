<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import { formatDate, formatMoney, formatPrice } from '@/format'

const props = defineProps({
    form: { type: Object, required: true },
    services: { type: Array, default: () => [] },
    windows: { type: Array, default: () => [] },
    discountTypes: { type: Array, default: () => [] },
    occasions: { type: Array, default: () => [] },
})

const page = usePage()
const catalogLabel = computed(() => (page.props.tenant?.labels?.catalog || 'Serviços').toLowerCase())
const percent = computed(() => Number(props.form.discount_type) === 1)
const chosen = computed(() => props.services.filter((service) => props.form.service_ids.includes(service.id)))

const sample = computed(() => {
    const pool = (chosen.value.length ? chosen.value : props.services).filter((service) => Number(service.price) > 0)

    return pool[0] || null
})

const samplePrice = computed(() => {
    if (!sample.value) {
        return null
    }

    const price = Number(sample.value.price)
    const value = Number(props.form.discount_value || 0)
    const discount = percent.value ? price * value / 100 : value

    return Math.max(0, Math.round((price - Math.min(discount, price)) * 100) / 100)
})

const discountLabel = computed(() => {
    const value = Number(props.form.discount_value || 0)

    return percent.value ? `-${value.toLocaleString('pt-BR')}%` : `-${formatMoney(value)}`
})

function useOccasion(occasion) {
    props.form.name = props.form.name || occasion.name
    props.form.starts_on = occasion.starts_on
    props.form.ends_on = occasion.ends_on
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
                <h2 class="text-sm font-bold text-zinc-800 mb-1">A promoção</h2>
                <p class="text-xs text-zinc-500 mb-4">Datas comemorativas prontas: um toque preenche o nome e o período.</p>

                <div class="flex flex-wrap gap-2 mb-5" data-occasions>
                    <button
                        v-for="occasion in occasions"
                        :key="occasion.name"
                        type="button"
                        @click="useOccasion(occasion)"
                        class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-white ring-1 ring-zinc-200 text-zinc-600 brand-hover transition"
                    >
                        {{ occasion.name }} · {{ formatDate(occasion.starts_on).slice(0, 5) }} a {{ formatDate(occasion.ends_on).slice(0, 5) }}
                    </button>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome" required />
                        <TextInput v-model="form.name" placeholder="Dia das Mães, Black Friday, Semana do cliente..." />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Descrição" />
                        <TextInput v-model="form.description" placeholder="Aparece para o cliente. Ex: presente para quem cuida de você." />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div>
                        <InputLabel value="Tipo de desconto" required />
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                v-for="type in discountTypes"
                                :key="type.value"
                                type="button"
                                @click="form.discount_type = type.value"
                                class="px-3 py-2.5 rounded-xl text-sm font-semibold border transition-all"
                                :class="Number(form.discount_type) === type.value ? 'brand-solid' : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                {{ type.label }}
                            </button>
                        </div>
                        <InputError :message="form.errors.discount_type" />
                    </div>

                    <div>
                        <InputLabel :value="percent ? 'Desconto (%)' : 'Desconto (R$)'" required />
                        <NumberInput v-if="percent" v-model="form.discount_value" placeholder="20" suffix="%" :max-digits="3" />
                        <MoneyInput v-else v-model="form.discount_value" placeholder="10,00" />
                        <InputError :message="form.errors.discount_value" />
                    </div>
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Quando vale</h2>

                <div class="grid gap-2.5 sm:grid-cols-2 mb-5">
                    <button
                        v-for="option in windows"
                        :key="option.value"
                        type="button"
                        @click="form.applies_by = option.value"
                        class="text-left px-4 py-3 rounded-xl border transition-all"
                        :class="Number(form.applies_by) === option.value ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                    >
                        <span class="block text-sm font-semibold">{{ option.label }}</span>
                        <span class="block text-xs opacity-80 mt-0.5">{{ option.description }}</span>
                    </button>
                </div>
                <InputError :message="form.errors.applies_by" />

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <InputLabel value="De" required />
                        <TextInput v-model="form.starts_on" type="date" />
                        <InputError :message="form.errors.starts_on" />
                    </div>
                    <div>
                        <InputLabel value="Até" required />
                        <TextInput v-model="form.ends_on" type="date" />
                        <InputError :message="form.errors.ends_on" />
                    </div>
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">O que entra</h2>
                <p class="text-xs text-zinc-500 mb-5">Sem nada marcado, vale para todos os {{ catalogLabel }}.</p>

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
                <InputError :message="form.errors.service_ids" />
            </section>
        </div>

        <div class="space-y-6">
            <section class="surface p-5 sm:p-6 space-y-5">
                <div>
                    <InputLabel value="Cupom" />
                    <TextInput v-model="form.code" placeholder="Em branco = automática" />
                    <p class="text-xs text-zinc-500 mt-1.5">
                        Com cupom, só ganha quem digitar o código no fim do agendamento. Sem cupom, vale para todo mundo no período.
                    </p>
                    <InputError :message="form.errors.code" />
                </div>

                <div>
                    <InputLabel value="Limite de usos" />
                    <NumberInput v-model="form.max_uses" placeholder="Sem limite" suffix="usos" :max-digits="6" />
                    <p class="text-xs text-zinc-500 mt-1.5">Quando esgota, a promoção some da página sozinha.</p>
                    <InputError :message="form.errors.max_uses" />
                </div>

                <div>
                    <InputLabel value="Situação" />
                    <StatusToggle v-model="form.active" />
                </div>
            </section>

            <section class="surface-sunken border-0 p-5">
                <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                <div class="flex items-center gap-2 flex-wrap">
                    <p class="text-sm font-bold text-zinc-800 break-words">{{ form.name || 'Nome da promoção' }}</p>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold brand-solid">{{ discountLabel }}</span>
                </div>
                <p v-if="form.code" class="text-xs text-zinc-500 mt-1">Cupom <span class="font-mono font-semibold">{{ String(form.code).toUpperCase() }}</span></p>
                <p v-if="sample" class="text-sm text-zinc-600 mt-2">
                    {{ sample.name }}:
                    <span class="line-through text-zinc-500 mr-1">{{ formatMoney(sample.price) }}</span>
                    <span class="font-bold text-zinc-900">{{ formatMoney(samplePrice) }}</span>
                </p>
            </section>
        </div>
    </div>
</template>
