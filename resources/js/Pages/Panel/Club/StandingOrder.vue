<script setup>
import { computed, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import { formatMoney } from '@/format'
import { everyWeekday } from '@/clubSchedule'

const props = defineProps({
    membership: { type: Object, required: true },
    standing: { type: Object, default: null },
    products: { type: Array, default: () => [] },
    weekdays: { type: Array, default: () => [] },
    windows: { type: Object, default: () => ({}) },
    fulfillments: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
})

const editing = computed(() => props.standing !== null)

const form = useForm({
    weekday: props.standing?.weekday ?? 5,
    start_time: props.standing?.start_time ?? '',
    fulfillment: props.standing?.fulfillment ?? (props.fulfillments[0]?.value ?? 1),
    delivery_address: props.standing?.delivery_address ?? '',
    location_id: props.standing?.location_id ?? (props.locations.length === 1 ? props.locations[0].id : null),
    active: props.standing?.active ?? true,
    items: (props.standing?.items || []).filter((item) => item.available).map((item) => ({ service_id: item.service_id, quantity: item.quantity })),
})

const times = computed(() => props.windows[form.weekday] || props.windows[String(form.weekday)] || [])
const isDelivery = computed(() => Number(form.fulfillment) === 2)

watch(() => form.weekday, () => {
    if (!times.value.includes(form.start_time)) {
        form.start_time = times.value[0] || ''
    }
}, { immediate: !props.standing })

function quantity(productId) {
    return form.items.find((item) => item.service_id === productId)?.quantity || 0
}

function change(productId, delta) {
    const next = Math.max(0, Math.min(99, quantity(productId) + delta))
    const others = form.items.filter((item) => item.service_id !== productId)

    form.items = next > 0 ? [...others, { service_id: productId, quantity: next }] : others
}

const total = computed(() => form.items.reduce((sum, item) => {
    const product = props.products.find((candidate) => candidate.id === item.service_id)

    return sum + Number(product?.price || 0) * item.quantity
}, 0))

const unavailable = computed(() => (props.standing?.items || []).filter((item) => !item.available))

function submit() {
    if (editing.value) {
        form.put(`/painel/clube/pedidos-fixos/${props.standing.id}`)
    } else {
        form.post(`/painel/clube/membros/${props.membership.id}/pedidos-fixos`)
    }
}
</script>

<template>
    <Head :title="editing ? 'Editar pedido fixo' : 'Novo pedido fixo'" />

    <PanelLayout :title="editing ? 'Editar pedido fixo' : 'Novo pedido fixo'" :subtitle="`${membership.customer} · ${membership.plan || 'Assinatura'}`">
        <form @submit.prevent="submit" class="grid gap-6 lg:grid-cols-3" data-standing-form>
            <div class="lg:col-span-2 space-y-6">
                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Quando</h2>
                    <p class="text-xs text-zinc-500 mb-5">
                        O sistema cria o pedido sozinho para os próximos 7 dias, toda semana. Se a janela estiver cheia ou o dia
                        fechado, aquela semana é pulada e você recebe um aviso.
                    </p>

                    <InputLabel value="Dia da semana" required />
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="day in weekdays"
                            :key="day.value"
                            type="button"
                            @click="form.weekday = day.value"
                            class="px-3 py-2 rounded-xl border text-sm font-semibold transition-all"
                            :class="form.weekday === day.value ? 'brand-solid' : 'bg-white border-zinc-300 text-zinc-600 hover:border-zinc-400'"
                        >
                            {{ day.label }}
                        </button>
                    </div>
                    <InputError :message="form.errors.weekday" />

                    <div class="mt-5">
                        <InputLabel value="Janela" required />
                        <div v-if="times.length" class="flex flex-wrap gap-2">
                            <button
                                v-for="time in times"
                                :key="time"
                                type="button"
                                @click="form.start_time = time"
                                class="px-3 py-2 rounded-xl border text-sm font-semibold transition-all"
                                :class="form.start_time === time ? 'brand-solid' : 'bg-white border-zinc-300 text-zinc-600 hover:border-zinc-400'"
                            >
                                {{ time }}
                            </button>
                        </div>
                        <p v-else class="text-sm text-amber-600">O negócio não abre neste dia. Escolha outro dia.</p>
                        <InputError :message="form.errors.start_time" />
                    </div>
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Produtos</h2>
                    <p class="text-xs text-zinc-500 mb-5">Os itens cobertos pela assinatura entram no saldo do mês; o que passar é cobrado normalmente, com o preço do dia.</p>

                    <p v-if="unavailable.length" class="text-xs font-semibold text-amber-600 mb-4" data-standing-unavailable>
                        {{ unavailable.map((item) => item.name).join(', ') }} não está mais à venda e saiu do pedido.
                    </p>

                    <div v-if="products.length" class="space-y-2">
                        <div v-for="product in products" :key="product.id" class="surface-quiet px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-zinc-800 break-words">{{ product.name }}</p>
                                <p class="text-xs text-zinc-500">{{ formatMoney(product.price) }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="change(product.id, -1)" :disabled="!quantity(product.id)" class="w-9 h-9 rounded-xl bg-zinc-100 text-zinc-700 font-bold disabled:opacity-40" aria-label="Remover um">−</button>
                                <span class="w-6 text-center text-sm font-bold tabular-nums">{{ quantity(product.id) }}</span>
                                <button type="button" @click="change(product.id, 1)" class="w-9 h-9 rounded-xl brand-soft font-bold" aria-label="Adicionar um">+</button>
                            </div>
                        </div>
                    </div>
                    <p v-else class="text-sm text-zinc-500">Cadastre um produto antes.</p>
                    <InputError :message="form.errors.items" />
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-4">Como recebe</h2>

                    <div class="grid gap-2.5 sm:grid-cols-2">
                        <button
                            v-for="option in fulfillments"
                            :key="option.value"
                            type="button"
                            @click="form.fulfillment = option.value"
                            class="text-left px-4 py-3 rounded-xl border transition-all"
                            :class="Number(form.fulfillment) === option.value ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                        >
                            <span class="block text-sm font-semibold">{{ option.label }}</span>
                            <span class="block text-xs opacity-80 mt-0.5">{{ option.description }}</span>
                        </button>
                    </div>
                    <InputError :message="form.errors.fulfillment" />

                    <div v-if="isDelivery" class="mt-4">
                        <InputLabel value="Endereço de entrega" required />
                        <textarea
                            v-model="form.delivery_address"
                            rows="2"
                            placeholder="Rua, número, complemento e bairro"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                        <InputError :message="form.errors.delivery_address" />
                    </div>

                    <div v-if="!isDelivery && locations.length > 1" class="mt-4">
                        <InputLabel value="Onde retirar" />
                        <select
                            v-model.number="form.location_id"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="place in locations" :key="place.id" :value="place.id">{{ place.name }}</option>
                        </select>
                        <InputError :message="form.errors.location_id" />
                    </div>
                </section>
            </div>

            <div class="space-y-6">
                <section class="surface-sunken border-0 p-5">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <p class="text-sm font-bold text-zinc-800 break-words">
                        {{ everyWeekday(form.weekday) }}<template v-if="form.start_time">, {{ form.start_time }}</template>
                    </p>
                    <p class="text-xs text-zinc-500 mt-1 break-words">
                        <template v-if="form.items.length">
                            {{ form.items.map((item) => `${item.quantity}× ${products.find((product) => product.id === item.service_id)?.name || ''}`).join(', ') }}
                        </template>
                        <template v-else>Nenhum produto ainda</template>
                    </p>
                    <p class="text-xs text-zinc-400 mt-2">Avulso, sairia {{ formatMoney(total) }} por semana.</p>
                </section>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                    >
                        {{ form.processing ? 'Salvando...' : editing ? 'Salvar pedido fixo' : 'Criar pedido fixo' }}
                    </button>
                    <Link
                        href="/painel/clube?aba=membros"
                        class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                    >
                        Cancelar
                    </Link>
                </div>
            </div>
        </form>
    </PanelLayout>
</template>
