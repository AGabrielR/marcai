<script setup>
import { computed } from 'vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import { formatMoney, formatPrice } from '@/format'

const props = defineProps({
    form: { type: Object, required: true },
    services: { type: Array, default: () => [] },
})

const unlimited = computed({
    get: () => !props.form.limited,
    set: (value) => {
        props.form.limited = !value

        if (!value && !props.form.uses_per_cycle) {
            props.form.uses_per_cycle = 4
        }
    },
})

const chosen = computed(() => props.services.filter((service) => props.form.service_ids.includes(service.id)))

const fullPrice = computed(() => {
    if (unlimited.value || !chosen.value.length) {
        return null
    }

    const cheapest = Math.min(...chosen.value.map((service) => Number(service.price || 0)))

    return cheapest * Number(props.form.uses_per_cycle || 0)
})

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
                <h2 class="text-sm font-bold text-zinc-800 mb-1">O clube</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    O cliente paga por mês e usa os serviços do clube sem pagar cada atendimento.
                </p>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome do clube" required />
                        <TextInput v-model="form.name" placeholder="Clube da Unha, Barba em dia..." />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Descrição" />
                        <textarea
                            v-model="form.description"
                            rows="2"
                            placeholder="Aparece para o cliente na página de agendamento. Ex: 4 manicures por mês, com prioridade na agenda."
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
                            <span class="block text-sm font-semibold">Um número de vezes por mês</span>
                            <span class="block text-xs opacity-80 mt-0.5">Ex: 4 manicures por mês</span>
                        </button>
                        <button
                            type="button"
                            @click="unlimited = true"
                            class="text-left px-4 py-3 rounded-xl border transition-all"
                            :class="unlimited ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                        >
                            <span class="block text-sm font-semibold">À vontade</span>
                            <span class="block text-xs opacity-80 mt-0.5">Quantas vezes quiser no mês</span>
                        </button>
                    </div>

                    <div v-if="!unlimited" class="mt-4 max-w-xs">
                        <InputLabel value="Vezes por mês" required />
                        <NumberInput v-model="form.uses_per_cycle" placeholder="4" suffix="vezes" :max-digits="3" />
                    </div>
                    <InputError :message="form.errors.uses_per_cycle" />
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Serviços cobertos</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    Só esses serviços usam o clube. Os outros continuam cobrados normalmente.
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
                <p v-else class="text-sm text-zinc-500">Cadastre um serviço antes de criar o clube.</p>
                <InputError :message="form.errors.service_ids" />
            </section>
        </div>

        <div class="space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-4">Situação</h2>
                <StatusToggle v-model="form.active" />
                <p class="text-xs text-zinc-500 mt-3">
                    Clube inativo não aparece para novos clientes. Quem já é membro continua com o benefício.
                </p>
            </section>

            <section class="surface-sunken border-0 p-5">
                <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                <p class="text-sm font-bold text-zinc-800 break-words">{{ form.name || 'Nome do clube' }}</p>
                <p class="text-lg font-bold text-zinc-900 mt-1">
                    {{ formatMoney(form.price) }} <span class="text-sm font-medium text-zinc-500">por mês</span>
                </p>
                <p class="text-xs text-zinc-500 mt-1">
                    {{ unlimited ? 'À vontade' : `${form.uses_per_cycle || 0} vezes por mês` }}
                    <template v-if="chosen.length"> · {{ chosen.map((item) => item.name).join(', ') }}</template>
                </p>
                <p v-if="fullPrice" class="text-xs text-zinc-400 mt-2">
                    Avulso, sairia a partir de {{ formatMoney(fullPrice) }} por mês.
                </p>
            </section>
        </div>
    </div>
</template>
