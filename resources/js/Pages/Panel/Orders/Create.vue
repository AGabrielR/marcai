<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import PhoneInput from '@/Components/PhoneInput.vue'
import { formatMoney, formatPrice } from '@/format'
import { readableOn } from '@/contrast'

const props = defineProps({
    products: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
    delivery: { type: Object, default: () => ({ enabled: false, fee: 0 }) },
    today: { type: String, default: '' },
})

const PICKUP = 1
const DELIVERY = 2

const quantities = ref({})
const windows = ref([])
const loadingWindows = ref(false)

const form = useForm({
    items: [],
    fulfillment: PICKUP,
    delivery_address: '',
    location_id: props.locations[0]?.id ?? null,
    scheduled_date: props.today,
    start_time: '',
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    notes: '',
})

const chosen = computed(() => props.products
    .filter((product) => (quantities.value[product.id] || 0) > 0)
    .map((product) => ({
        ...product,
        quantity: quantities.value[product.id],
        total: Math.round(Number(product.price || 0) * quantities.value[product.id] * 100) / 100,
    })))

const itemCount = computed(() => chosen.value.reduce((sum, item) => sum + item.quantity, 0))
const subtotal = computed(() => Math.round(chosen.value.reduce((sum, item) => sum + item.total, 0) * 100) / 100)
const deliveryFee = computed(() => (form.fulfillment === DELIVERY ? Number(props.delivery.fee || 0) : 0))
const total = computed(() => Math.round((subtotal.value + deliveryFee.value) * 100) / 100)

function quantityOf(product) {
    return quantities.value[product.id] || 0
}

function change(product, delta) {
    const next = Math.max(0, Math.min(999, quantityOf(product) + delta))

    quantities.value = { ...quantities.value, [product.id]: next }
}

async function loadWindows() {
    const reference = props.products[0]

    if (!reference || !form.scheduled_date) {
        windows.value = []
        return
    }

    loadingWindows.value = true

    try {
        const params = new URLSearchParams({ service: reference.id, date: form.scheduled_date })

        if (form.location_id) {
            params.set('location', form.location_id)
        }

        const response = await fetch(`/painel/agendamentos/disponibilidade?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        })
        const data = await response.json()

        windows.value = data.slots || []
    } finally {
        loadingWindows.value = false
    }
}

function windowNote(option) {
    if (!option.available) {
        return option.reason || 'Indisponível'
    }

    if (option.remaining === null || option.remaining === undefined) {
        return 'Livre'
    }

    return option.remaining === 1 ? '1 vaga' : `${option.remaining} vagas`
}

watch(
    () => [form.scheduled_date, form.location_id],
    async () => {
        form.start_time = ''
        await loadWindows()
    },
    { immediate: true }
)

function submit() {
    form
        .transform((data) => ({
            ...data,
            items: chosen.value.map((item) => ({ service_id: item.id, quantity: item.quantity })),
            delivery_address: data.fulfillment === DELIVERY ? data.delivery_address : null,
        }))
        .post('/painel/pedidos')
}
</script>

<template>
    <Head title="Novo pedido" />

    <PanelLayout title="Novo pedido" subtitle="Anote a encomenda que chegou por mensagem ou no balcão">
        <form @submit.prevent="submit" class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                <section class="surface p-4 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-5">Itens</h2>

                    <div v-if="products.length" class="space-y-2.5">
                        <div
                            v-for="product in products"
                            :key="product.id"
                            class="flex flex-wrap items-center gap-x-3 gap-y-2 surface-quiet px-3 sm:px-4 py-3"
                            :data-product="product.id"
                        >
                            <img
                                v-if="product.image_url"
                                :src="product.image_url"
                                :alt="product.name"
                                class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl object-cover shrink-0"
                            >
                            <div
                                v-else
                                class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl flex items-center justify-center font-bold shrink-0"
                                :style="{ backgroundColor: product.color || '#a1a1aa', color: readableOn(product.color || '#a1a1aa') }"
                            >
                                {{ product.name.charAt(0).toUpperCase() }}
                            </div>

                            <div class="min-w-0 flex-1 basis-24">
                                <p class="text-sm font-semibold text-zinc-800 break-words">{{ product.name }}</p>
                                <p class="text-xs text-zinc-500">{{ formatPrice(product.price) }}</p>
                            </div>

                            <div class="flex items-center gap-1 sm:gap-1.5 shrink-0 ml-auto">
                                <button
                                    type="button"
                                    @click="change(product, -1)"
                                    :disabled="quantityOf(product) === 0"
                                    aria-label="Remover um"
                                    class="w-10 h-10 rounded-full bg-white ring-1 ring-zinc-200 text-zinc-600 text-lg font-semibold disabled:opacity-30 transition"
                                >
                                    −
                                </button>
                                <span class="w-7 sm:w-8 text-center text-sm font-bold text-zinc-800">{{ quantityOf(product) }}</span>
                                <button
                                    type="button"
                                    @click="change(product, 1)"
                                    aria-label="Adicionar um"
                                    class="w-10 h-10 rounded-full brand-solid text-lg font-semibold transition"
                                >
                                    +
                                </button>
                            </div>
                        </div>
                    </div>

                    <p v-else class="text-sm text-zinc-500">
                        Nenhum produto ativo. Cadastre em
                        <Link href="/painel/servicos" class="font-semibold brand-text">Produtos</Link>.
                    </p>
                    <InputError :message="form.errors.items" />
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-5">Como o cliente recebe</h2>

                    <div class="grid gap-2.5 sm:grid-cols-2">
                        <button
                            type="button"
                            @click="form.fulfillment = PICKUP"
                            class="text-left px-4 py-3 rounded-xl border transition-all"
                            :class="form.fulfillment === PICKUP ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                        >
                            <span class="block text-sm font-semibold">Retirada</span>
                            <span class="block text-xs opacity-80 mt-0.5">O cliente busca no local combinado</span>
                        </button>
                        <button
                            v-if="delivery.enabled"
                            type="button"
                            @click="form.fulfillment = DELIVERY"
                            class="text-left px-4 py-3 rounded-xl border transition-all"
                            :class="form.fulfillment === DELIVERY ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                        >
                            <span class="block text-sm font-semibold">Entrega</span>
                            <span class="block text-xs opacity-80 mt-0.5">Taxa de {{ formatMoney(delivery.fee) }}</span>
                        </button>
                    </div>
                    <InputError :message="form.errors.fulfillment" />

                    <div v-if="form.fulfillment === DELIVERY" class="mt-5">
                        <InputLabel value="Endereço de entrega" required />
                        <textarea
                            v-model="form.delivery_address"
                            rows="2"
                            placeholder="Rua, número, complemento e bairro"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                        <InputError :message="form.errors.delivery_address" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2 mt-5">
                        <div v-if="locations.length">
                            <InputLabel value="Unidade" />
                            <select
                                v-model.number="form.location_id"
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            >
                                <option v-for="location in locations" :key="location.id" :value="location.id">
                                    {{ location.name }}
                                </option>
                            </select>
                            <InputError :message="form.errors.location_id" />
                        </div>

                        <div>
                            <InputLabel value="Dia" required />
                            <TextInput v-model="form.scheduled_date" type="date" />
                            <InputError :message="form.errors.scheduled_date" />
                        </div>
                    </div>

                    <div class="mt-5">
                        <InputLabel :value="form.fulfillment === DELIVERY ? 'Janela de entrega' : 'Janela de retirada'" required />
                        <p v-if="loadingWindows" class="text-sm text-zinc-500 py-3">Carregando janelas...</p>

                        <div v-else-if="windows.length" class="grid grid-cols-3 sm:grid-cols-4 lg:grid-cols-5 gap-2">
                            <button
                                v-for="option in windows"
                                :key="option.time"
                                type="button"
                                @click="form.start_time = option.time"
                                :disabled="!option.available"
                                :title="option.reason || ''"
                                class="py-2 rounded-xl border transition-all disabled:opacity-40 disabled:cursor-not-allowed"
                                :class="form.start_time === option.time
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                <span class="block text-sm font-semibold">{{ option.time }}</span>
                                <span class="block text-xs opacity-80">{{ windowNote(option) }}</span>
                            </button>
                        </div>

                        <p v-else class="text-sm text-zinc-500 py-3">Fechado nesta data ou sem janelas disponíveis.</p>
                        <InputError :message="form.errors.start_time" />
                    </div>
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-5">Cliente</h2>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <InputLabel value="Nome" required />
                            <TextInput v-model="form.customer_name" placeholder="Nome de quem pediu" />
                            <InputError :message="form.errors.customer_name" />
                        </div>

                        <div>
                            <InputLabel value="Telefone / WhatsApp" required />
                            <PhoneInput v-model="form.customer_phone" />
                            <InputError :message="form.errors.customer_phone" />
                        </div>

                        <div class="sm:col-span-2">
                            <InputLabel value="E-mail" />
                            <TextInput v-model="form.customer_email" type="email" placeholder="Opcional" />
                            <InputError :message="form.errors.customer_email" />
                        </div>

                        <div class="sm:col-span-2">
                            <InputLabel value="Observações" />
                            <textarea
                                v-model="form.notes"
                                rows="3"
                                placeholder="Sabores, recado no cartão, ponto de referência..."
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            />
                            <InputError :message="form.errors.notes" />
                        </div>
                    </div>
                </section>
            </div>

            <div class="space-y-6">
                <section class="surface p-5 sm:p-6 lg:sticky lg:top-28" data-order-summary>
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-3">Resumo</p>

                    <p v-if="!chosen.length" class="text-sm text-zinc-500">Nenhum item ainda.</p>

                    <div v-else class="space-y-2">
                        <div v-for="item in chosen" :key="item.id" class="flex items-start justify-between gap-3 text-sm">
                            <span class="text-zinc-700 break-words min-w-0">{{ item.quantity }}x {{ item.name }}</span>
                            <span class="font-semibold text-zinc-800 shrink-0">{{ formatMoney(item.total) }}</span>
                        </div>
                        <div v-if="deliveryFee" class="flex items-start justify-between gap-3 text-sm">
                            <span class="text-zinc-500">Entrega</span>
                            <span class="font-semibold text-zinc-800 shrink-0">{{ formatMoney(deliveryFee) }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 mt-4 pt-4 border-t border-zinc-100">
                        <span class="text-sm text-zinc-500">{{ itemCount }} {{ itemCount === 1 ? 'item' : 'itens' }}</span>
                        <span class="text-lg font-bold text-zinc-900">{{ formatMoney(total) }}</span>
                    </div>
                    <p v-if="form.start_time" class="text-xs text-zinc-500 mt-2">
                        {{ form.fulfillment === DELIVERY ? 'Entrega' : 'Retirada' }} às {{ form.start_time }}
                    </p>
                    <p class="text-xs text-zinc-600 mt-3">O pedido entra já confirmado na sua lista.</p>
                </section>

                <div class="flex flex-col gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing || !chosen.length"
                        class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                    >
                        {{ form.processing ? 'Salvando...' : 'Criar pedido' }}
                    </button>
                    <Link
                        href="/painel/agendamentos"
                        class="px-5 py-2.5 text-center bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                    >
                        Cancelar
                    </Link>
                </div>
            </div>
        </form>
    </PanelLayout>
</template>
