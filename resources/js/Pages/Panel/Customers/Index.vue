<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import NumberInput from '@/Components/NumberInput.vue'

const props = defineProps({
    customers: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    inactiveOptions: { type: Array, default: () => [] },
})

const search = ref(props.filters.search || '')
const inactive = ref(props.filters.inactive || null)
const custom = ref(inactive.value && !props.inactiveOptions.includes(inactive.value) ? inactive.value : null)
const editingCustom = ref(custom.value !== null)

let timer = null

function reload() {
    router.get(
        '/painel/clientes',
        {
            search: search.value || undefined,
            inactive: inactive.value || undefined,
        },
        { preserveState: true, replace: true }
    )
}

watch(search, () => {
    clearTimeout(timer)
    timer = setTimeout(reload, 300)
})

function chooseInactive(days) {
    inactive.value = days
    editingCustom.value = false
    custom.value = null
    reload()
}

function applyCustom() {
    if (!custom.value || custom.value < 5 || custom.value > 365 || custom.value === inactive.value) {
        return
    }

    inactive.value = custom.value
    reload()
}
</script>

<template>
    <Head title="Clientes" />

    <PanelLayout title="Clientes" subtitle="Quem já passou pelo seu negócio">
        <div class="flex flex-col lg:flex-row lg:items-center gap-3 mb-6">
            <input
                v-model="search"
                type="search"
                aria-label="Buscar por nome ou telefone"
                placeholder="Nome ou telefone"
                class="w-full lg:max-w-sm rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
            />

            <HorizontalScroll class="w-full lg:w-fit" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
                <button
                    type="button"
                    :data-active="!inactive"
                    :aria-pressed="!inactive"
                    @click="chooseInactive(null)"
                    class="shrink-0 whitespace-nowrap px-4 py-1.5 text-sm font-semibold rounded-full transition-all"
                    :class="!inactive ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                >
                    Todos
                </button>
                <button
                    v-for="days in inactiveOptions"
                    :key="days"
                    type="button"
                    :data-active="inactive === days"
                    :aria-pressed="inactive === days"
                    @click="chooseInactive(days)"
                    class="shrink-0 whitespace-nowrap px-4 py-1.5 text-sm font-semibold rounded-full transition-all"
                    :class="inactive === days ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                >
                    Sem vir há {{ days }} dias
                </button>
                <button
                    type="button"
                    :data-active="editingCustom"
                    :aria-pressed="editingCustom"
                    @click="editingCustom = true"
                    class="shrink-0 whitespace-nowrap px-4 py-1.5 text-sm font-semibold rounded-full transition-all"
                    :class="editingCustom ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                    data-inactive-custom
                >
                    Outro prazo
                </button>
            </HorizontalScroll>

            <form v-if="editingCustom" class="flex items-center gap-2" @submit.prevent="applyCustom">
                <label class="flex items-center gap-2 text-sm text-zinc-600 whitespace-nowrap">
                    Sem vir há
                    <NumberInput v-model="custom" suffix="dias" placeholder="20" :max-digits="3" class="w-32" />
                </label>
                <button type="submit" class="px-4 py-2 rounded-xl text-sm font-semibold brand-solid disabled:opacity-60" :disabled="!custom || custom < 5 || custom > 365">Ver</button>
            </form>
        </div>

        <p v-if="inactive" class="text-sm text-zinc-500 mb-4">
            Quem já veio, não aparece há mais de {{ inactive }} dias e não tem nada marcado. Chame pelo WhatsApp.
        </p>

        <div v-if="customers.length" class="space-y-2.5">
            <div
                v-for="customer in customers"
                :key="customer.id"
                class="surface-row px-4 sm:px-5 py-4"
                data-customer-row
            >
              <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
                <Link
                    :href="`/painel/clientes/${customer.id}`"
                    class="flex items-center gap-3 sm:gap-4 min-w-0 flex-1 rounded-xl -m-1 p-1 hover:bg-zinc-50 transition-colors"
                >
                    <div class="w-11 h-11 rounded-xl brand-soft flex items-center justify-center font-bold shrink-0">
                        {{ customer.name.charAt(0).toUpperCase() }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-zinc-800 break-words">
                            {{ customer.name }}
                            <span v-if="customer.guardian" class="ml-1 align-middle text-xs font-semibold px-2 py-0.5 rounded-full bg-zinc-100 text-zinc-600">Dependente</span>
                        </p>
                        <p class="text-xs text-zinc-500 break-words">
                            <template v-if="customer.guardian">de {{ customer.guardian.name }} · </template>{{ customer.phone }}
                        </p>
                        <p class="sm:hidden text-xs text-zinc-600 mt-0.5">
                            {{ customer.visits }} {{ customer.visits === 1 ? 'atendimento' : 'atendimentos' }}
                        </p>
                        <p class="sm:hidden text-xs text-zinc-600">
                            {{ customer.last_visit ? `Última visita ${customer.last_visit}` : 'Ainda não veio' }}
                        </p>
                    </div>

                    <div class="hidden sm:block text-right shrink-0">
                        <p class="text-sm font-bold text-zinc-700">
                            {{ customer.visits }} {{ customer.visits === 1 ? 'atendimento' : 'atendimentos' }}
                        </p>
                        <p class="text-xs text-zinc-600">
                            {{ customer.last_visit ? `Última visita ${customer.last_visit}` : 'Ainda não veio' }}
                        </p>
                    </div>
                </Link>

                <a
                    v-if="customer.whatsapp_url"
                    :href="customer.whatsapp_url"
                    target="_blank"
                    rel="noopener"
                    class="shrink-0 inline-flex items-center justify-center gap-2 px-4 py-2 min-h-10 rounded-full text-sm font-semibold text-zinc-600 ring-1 ring-zinc-200 brand-hover transition-colors"
                >
                    WhatsApp
                </a>
              </div>

                <div v-if="customer.family.length" class="flex flex-wrap items-center gap-2 mt-3 pt-3 border-t border-zinc-100 sm:ml-[3.75rem]" data-family-chips>
                    <span class="text-xs font-semibold text-zinc-500">Família:</span>
                    <Link
                        v-for="member in customer.family"
                        :key="member.id"
                        :href="`/painel/clientes/${member.id}`"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-zinc-100 text-zinc-700 hover:bg-zinc-200 transition-colors"
                    >
                        {{ member.name }} · {{ member.visits }} {{ member.visits === 1 ? 'visita' : 'visitas' }}
                        <span v-if="member.new" class="w-1.5 h-1.5 rounded-full bg-amber-500" title="Novo na família" />
                    </Link>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            :title="inactive || search ? 'Ninguém encontrado' : 'Nenhum cliente ainda'"
            :description="inactive || search
                ? 'Tente outro nome, outro telefone ou outro período.'
                : 'Cada pessoa que agenda vira um cliente aqui, identificada pelo telefone.'"
        />
    </PanelLayout>
</template>
