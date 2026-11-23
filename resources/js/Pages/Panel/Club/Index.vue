<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import MetricCard from '@/Components/MetricCard.vue'
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import { formatMoney } from '@/format'
import { usageLabel } from '@/clubSchedule'

const props = defineProps({
    plans: { type: Array, default: () => [] },
    members: { type: Array, default: () => [] },
    charges: { type: Object, default: () => ({ unpaid: [], paid: [], totals: {} }) },
    customers: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    tab: { type: String, default: 'clubes' },
    today: { type: String, default: '' },
})

const tabs = computed(() => [
    { key: 'clubes', label: 'Planos', count: props.plans.length },
    { key: 'membros', label: 'Assinantes', count: props.members.filter((member) => member.status.value !== 3).length },
    { key: 'mensalidades', label: 'Mensalidades', count: props.charges.unpaid.length },
])

const activeTab = ref(props.tab)
const customerSearch = ref('')
const methods = ref({})

const memberForm = useForm({
    customer_id: null,
    club_plan_id: props.plans.find((plan) => plan.active)?.id ?? null,
    started_on: props.today,
    price: null,
})

const activePlans = computed(() => props.plans.filter((plan) => plan.active))

const matchingCustomers = computed(() => {
    const term = customerSearch.value.trim().toLowerCase()
    const digits = term.replace(/\D/g, '')

    if (!term) {
        return []
    }

    return props.customers
        .filter((customer) => customer.name.toLowerCase().includes(term) || (digits && (customer.phone || '').replace(/\D/g, '').includes(digits)))
        .slice(0, 8)
})

const selectedCustomer = computed(() => props.customers.find((customer) => customer.id === memberForm.customer_id) || null)
const selectedPlan = computed(() => props.plans.find((plan) => plan.id === memberForm.club_plan_id) || null)

function chooseTab(key) {
    activeTab.value = key

    try {
        const url = new URL(window.location.href)
        url.searchParams.set('aba', key)
        window.history.replaceState(window.history.state, '', url)
    } catch {
        return
    }
}

function toggle(plan) {
    router.patch(`/painel/clube/${plan.id}/toggle`, {}, { preserveScroll: true })
}

function destroy(plan) {
    if (!confirm(`Remover o plano "${plan.name}"?`)) {
        return
    }

    router.delete(`/painel/clube/${plan.id}`, { preserveScroll: true })
}

function addMember() {
    memberForm.post('/painel/clube/membros', {
        preserveScroll: true,
        onSuccess: () => {
            memberForm.reset('customer_id', 'price')
            customerSearch.value = ''
        },
    })
}

function setStatus(member, status, question) {
    if (question && !confirm(question)) {
        return
    }

    router.patch(`/painel/clube/membros/${member.id}`, { status }, { preserveScroll: true })
}

const fixedPath = computed(() => (page.props.tenant?.sells_products ? 'pedidos-fixos' : 'horarios-fixos'))

function toggleStanding(order) {
    router.patch(`/painel/clube/${fixedPath.value}/${order.id}/toggle`, {}, { preserveScroll: true })
}

function removeStanding(order) {
    const question = page.props.tenant?.sells_products
        ? 'Remover este pedido fixo? Os pedidos já criados continuam na agenda.'
        : 'Remover este horário fixo? Os horários já marcados continuam na agenda.'

    if (!confirm(question)) {
        return
    }

    router.delete(`/painel/clube/${fixedPath.value}/${order.id}`, { preserveScroll: true })
}

const editingId = ref(null)
const editForm = useForm({ club_plan_id: null, price: null })

function startEdit(member) {
    editingId.value = member.id
    editForm.clearErrors()
    editForm.club_plan_id = member.plan_id
    editForm.price = member.price
}

function plansFor(member) {
    return props.plans.filter((plan) => plan.active || plan.id === member.plan_id)
}

function saveEdit(member) {
    editForm.put(`/painel/clube/membros/${member.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null
        },
    })
}

const page = usePage()
const visits = computed(() => `${page.props.tenant?.labels?.club?.visit || 'atendimento'}s`)

function usage(member) {
    return usageLabel(member, Boolean(page.props.tenant?.sells_products))
}

function pay(charge) {
    router.patch(`/painel/clube/mensalidades/${charge.id}/pagamento`, { payment_method: methods.value[charge.id] ?? null }, { preserveScroll: true })
}

function undo(charge) {
    router.delete(`/painel/clube/mensalidades/${charge.id}/pagamento`, { preserveScroll: true })
}

function charged(charge) {
    router.patch(`/painel/clube/mensalidades/${charge.id}/cobrado`, {}, { preserveScroll: true, preserveState: true })
}
</script>

<template>
    <Head title="Assinaturas" />

    <PanelLayout title="Assinaturas" subtitle="Planos mensais para o cliente fiel">
        <template #actions>
            <Link
                href="/painel/clube/novo"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Novo plano</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <HorizontalScroll class="mb-6 w-full sm:w-fit" inner-class="flex gap-1 surface-quiet p-1 rounded-xl">
            <button
                v-for="item in tabs"
                :key="item.key"
                type="button"
                :data-active="activeTab === item.key"
                @click="chooseTab(item.key)"
                class="shrink-0 whitespace-nowrap flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-lg transition-all"
                :class="activeTab === item.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
            >
                {{ item.label }}
                <span class="px-1.5 py-0.5 rounded-md text-xs font-bold" :class="activeTab === item.key ? 'brand-soft' : 'bg-zinc-200 text-zinc-500'">
                    {{ item.count }}
                </span>
            </button>
        </HorizontalScroll>

        <div v-show="activeTab === 'clubes'">
            <div v-if="plans.length" class="space-y-2.5">
                <div
                    v-for="plan in plans"
                    :key="plan.id"
                    class="flex flex-wrap sm:flex-nowrap items-start sm:items-center gap-x-3 gap-y-2 sm:gap-4 surface-row px-4 sm:px-5 py-4"
                    data-club-plan
                >
                    <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl brand-soft flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V7Zm10-2v14" />
                        </svg>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                            <p class="font-semibold text-zinc-800 break-words min-w-0">{{ plan.name }}</p>
                            <StatusBadge :label="plan.active ? 'Ativo' : 'Inativo'" :color="plan.active ? 'green' : 'zinc'" />
                        </div>
                        <p class="text-sm text-zinc-600 mt-0.5">
                            <span class="font-semibold text-zinc-800">{{ formatMoney(plan.price) }}</span> por mês · {{ plan.uses_label }}
                        </p>
                        <p class="text-xs text-zinc-500 break-words mt-0.5">{{ plan.services.map((service) => service.name).join(', ') }}</p>
                        <p v-if="plan.schedule_label" class="text-xs font-semibold brand-text break-words mt-0.5">Vale: {{ plan.schedule_label }}</p>
                    </div>

                    <div class="flex flex-col sm:items-end shrink-0 sm:mr-2">
                        <p class="text-sm font-bold text-zinc-700">{{ plan.members_count }}</p>
                        <p class="text-xs text-zinc-600">{{ plan.members_count === 1 ? 'assinante' : 'assinantes' }}</p>
                    </div>

                    <div class="w-full sm:w-auto flex items-center justify-end gap-1 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                        <button type="button" @click="toggle(plan)" :title="plan.active ? 'Desativar plano' : 'Ativar plano'" class="p-2 rounded-lg text-zinc-500 brand-hover transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 2v10" />
                            </svg>
                        </button>
                        <Link :href="`/painel/clube/${plan.id}/editar`" title="Editar clube" class="p-2 rounded-lg text-zinc-500 brand-hover transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.9 3.9 3.2 3.2L8 19.2l-4.2 1 1-4.2L16.9 3.9Z" />
                            </svg>
                        </Link>
                        <button type="button" @click="destroy(plan)" title="Remover plano" class="p-2 rounded-lg text-zinc-500 hover:text-red-500 hover:bg-red-50 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <EmptyState
                v-else
                title="Nenhum plano ainda"
                description="Crie um plano mensal, como 4 manicures por mês ou barba à vontade, e o cliente fiel paga uma vez só."
            >
                <template #action>
                    <Link href="/painel/clube/novo" class="inline-flex items-center gap-2 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors">
                        Criar o primeiro plano
                    </Link>
                </template>
            </EmptyState>
        </div>

        <div v-show="activeTab === 'membros'" class="space-y-6">
            <section v-if="activePlans.length" class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Adicionar assinante</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    Os próximos agendamentos desse cliente nos serviços do plano já entram cobertos. A mensalidade vence
                    no primeiro dia de cada mês da assinatura; sem pagamento registrado em 5 dias, a assinatura é encerrada sozinha.
                </p>

                <form @submit.prevent="addMember" class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Cliente" required />
                        <div v-if="selectedCustomer" class="flex items-center justify-between gap-3 surface-quiet px-4 py-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-zinc-800 break-words">{{ selectedCustomer.name }}</p>
                                <p class="text-xs text-zinc-500">{{ selectedCustomer.phone }}</p>
                            </div>
                            <button type="button" @click="memberForm.customer_id = null" class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50 shrink-0">Trocar</button>
                        </div>
                        <template v-else>
                            <TextInput v-model="customerSearch" placeholder="Busque pelo nome ou telefone" />
                            <div class="mt-2 space-y-1.5">
                                <button
                                    v-for="customer in matchingCustomers"
                                    :key="customer.id"
                                    type="button"
                                    @click="memberForm.customer_id = customer.id"
                                    class="w-full flex items-center justify-between gap-3 text-left px-4 py-2.5 rounded-xl bg-white ring-1 ring-zinc-200 hover:ring-zinc-300 transition"
                                >
                                    <span class="text-sm font-semibold text-zinc-700 break-words min-w-0">{{ customer.name }}</span>
                                    <span class="text-xs text-zinc-600 shrink-0">{{ customer.phone }}</span>
                                </button>
                                <p v-if="customerSearch.trim() && !matchingCustomers.length" class="text-sm text-zinc-500 py-2">
                                    Ninguém com esse nome. O cliente aparece aqui depois do primeiro agendamento.
                                </p>
                            </div>
                        </template>
                        <InputError :message="memberForm.errors.customer_id" />
                    </div>

                    <div>
                        <InputLabel value="Plano" required />
                        <select
                            v-model.number="memberForm.club_plan_id"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="plan in activePlans" :key="plan.id" :value="plan.id">
                                {{ plan.name }} · {{ formatMoney(plan.price) }}
                            </option>
                        </select>
                        <InputError :message="memberForm.errors.club_plan_id" />
                    </div>

                    <div>
                        <InputLabel value="Começa em" />
                        <TextInput v-model="memberForm.started_on" type="date" />
                        <p class="text-xs text-zinc-500 mt-1.5">O mês da assinatura conta a partir desse dia.</p>
                        <InputError :message="memberForm.errors.started_on" />
                    </div>

                    <div>
                        <InputLabel value="Mensalidade combinada" />
                        <MoneyInput v-model="memberForm.price" :placeholder="selectedPlan ? formatMoney(selectedPlan.price).replace('R$', '').trim() : '0,00'" />
                        <p class="text-xs text-zinc-500 mt-1.5">Em branco, vale o preço do plano.</p>
                        <InputError :message="memberForm.errors.price" />
                    </div>

                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="memberForm.processing || !memberForm.customer_id"
                            class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                        >
                            {{ memberForm.processing ? 'Salvando...' : 'Adicionar assinante' }}
                        </button>
                    </div>
                </form>
            </section>

            <div v-if="members.length" class="space-y-2.5">
                <div
                    v-for="member in members"
                    :key="member.id"
                    class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4 surface-row px-4 sm:px-5 py-4"
                    data-club-member
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                            <Link v-if="member.customer" :href="`/painel/clientes/${member.customer.id}`" class="font-semibold text-zinc-800 break-words min-w-0 hover:underline">
                                {{ member.customer.name }}
                            </Link>
                            <p v-else class="font-semibold text-zinc-500">Cliente removido</p>
                            <StatusBadge :label="member.status.label" :color="member.status.color" />
                        </div>
                        <p class="text-sm text-zinc-600 mt-0.5 break-words">{{ member.plan?.name }} · {{ formatMoney(member.price) }} por mês</p>
                        <p class="text-xs text-zinc-500 mt-0.5">{{ usage(member) }}<template v-if="member.period"> · mês de {{ member.period }}</template><template v-if="member.package_since"> · pacote desde {{ member.package_since }}</template></p>
                        <p class="text-xs text-zinc-600">Desde {{ member.started_on }}<template v-if="member.customer"> · {{ member.customer.phone }}</template></p>
                        <p v-if="member.status.value === 3" class="text-xs font-semibold text-red-600 mt-1" data-club-cancelled>
                            Encerrada em {{ member.cancelled_at }}<template v-if="member.cancellation_reason">: {{ member.cancellation_reason }}</template>
                        </p>

                        <div
                            v-if="member.status.value !== 3 && editingId !== member.id"
                            class="mt-3 pt-3 border-t border-zinc-100 space-y-2"
                            data-standing-orders
                        >
                            <div v-for="order in member.standing_orders || []" :key="order.id" class="text-sm" data-standing-order>
                                <p class="font-semibold break-words" :class="order.active ? 'text-zinc-700' : 'text-zinc-500 line-through'">{{ order.label }}</p>
                                <p class="text-zinc-500 break-words">{{ order.detail }}</p>
                                <div class="flex flex-wrap items-center gap-3 mt-1">
                                    <span v-if="!order.active" class="text-xs font-semibold text-amber-600">Pausado</span>
                                    <Link :href="`/painel/clube/${fixedPath}/${order.id}/editar`" class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold brand-text hover:bg-zinc-50">Editar</Link>
                                    <button type="button" @click="toggleStanding(order)" class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 text-xs font-semibold">
                                        {{ order.active ? 'Pausar' : 'Retomar' }}
                                    </button>
                                    <button type="button" @click="removeStanding(order)" class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50">Remover</button>
                                </div>
                            </div>
                            <Link
                                :href="`/painel/clube/membros/${member.id}/${fixedPath}/novo`"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold brand-text hover:bg-zinc-50"
                                data-standing-new
                            >
                                {{ page.props.tenant?.sells_products ? '+ Pedido fixo' : '+ Horário fixo' }}
                            </Link>
                        </div>

                        <form v-if="editingId === member.id" @submit.prevent="saveEdit(member)" class="grid gap-3 sm:grid-cols-2 mt-4 pt-4 border-t border-zinc-100" data-club-member-edit>
                            <div>
                                <InputLabel value="Plano" />
                                <select
                                    v-model.number="editForm.club_plan_id"
                                    class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                                >
                                    <option v-for="plan in plansFor(member)" :key="plan.id" :value="plan.id">{{ plan.name }} · {{ formatMoney(plan.price) }}</option>
                                </select>
                                <InputError :message="editForm.errors.club_plan_id" />
                            </div>
                            <div>
                                <InputLabel value="Mensalidade combinada" />
                                <MoneyInput v-model="editForm.price" placeholder="120,00" />
                                <InputError :message="editForm.errors.price" />
                            </div>
                            <p class="sm:col-span-2 text-xs text-zinc-500">
                                O valor novo vale para as próximas mensalidades e atualiza a que está em aberto. Trocar de plano recalcula os próximos {{ visits }}.
                            </p>
                            <div class="sm:col-span-2 flex gap-2">
                                <button type="submit" :disabled="editForm.processing" class="px-4 py-2 rounded-full text-xs font-semibold brand-solid disabled:opacity-60">
                                    Salvar
                                </button>
                                <button type="button" @click="editingId = null" class="px-4 py-2 rounded-full text-xs font-semibold text-zinc-600 ring-1 ring-zinc-200">
                                    Voltar
                                </button>
                            </div>
                        </form>
                    </div>

                    <div v-if="editingId !== member.id" class="flex flex-wrap items-center gap-2 shrink-0 pt-3 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                        <button
                            v-if="member.status.value !== 3"
                            type="button"
                            @click="startEdit(member)"
                            class="px-3 py-2 rounded-xl text-xs font-semibold bg-zinc-100 text-zinc-700 hover:bg-zinc-200 transition-colors"
                        >
                            Editar
                        </button>
                        <button
                            v-if="member.status.value === 1"
                            type="button"
                            @click="setStatus(member, 2, `Pausar a assinatura? Os próximos ${visits} voltam a ser cobrados normalmente.`)"
                            class="px-3 py-2 rounded-xl text-xs font-semibold bg-amber-50 text-amber-700 hover:bg-amber-100 transition-colors"
                        >
                            Pausar
                        </button>
                        <button
                            v-else
                            type="button"
                            @click="setStatus(member, 1)"
                            class="px-3 py-2 rounded-xl text-xs font-semibold brand-soft transition-colors"
                        >
                            Reativar
                        </button>
                        <button
                            v-if="member.status.value !== 3"
                            type="button"
                            @click="setStatus(member, 3, `Cancelar a assinatura de ${member.customer?.name || 'este cliente'}?`)"
                            class="px-3 py-2 rounded-xl text-xs font-semibold bg-zinc-100 text-zinc-600 hover:text-red-600 hover:bg-red-50 transition-colors"
                        >
                            Cancelar
                        </button>
                    </div>
                </div>
            </div>

            <EmptyState
                v-else
                title="Nenhum assinante ainda"
                :description="activePlans.length ? 'Adicione o primeiro assinante no formulário acima.' : 'Crie um plano antes de adicionar assinantes.'"
            />
        </div>

        <div v-show="activeTab === 'mensalidades'" class="space-y-6">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <MetricCard label="Assinantes ativos" :value="charges.totals.members ?? 0" />
                <MetricCard label="Receita mensal das assinaturas" :value="formatMoney(charges.totals.monthly)" />
                <MetricCard label="Em aberto" :value="formatMoney(charges.totals.unpaid)" />
                <MetricCard label="Recebido este mês" :value="formatMoney(charges.totals.paid_this_month)" tone="green" />
            </div>

            <section>
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Em aberto</h2>
                <p class="text-xs text-zinc-500 mb-3">Sem pagamento registrado em 5 dias do início do mês da assinatura, ela é encerrada sozinha.</p>
                <div v-if="charges.unpaid.length" class="space-y-2.5">
                    <div
                        v-for="charge in charges.unpaid"
                        :key="charge.id"
                        class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4 surface-row px-4 sm:px-5 py-4"
                        data-club-charge
                    >
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-amber-600">{{ formatMoney(charge.amount) }}</p>
                            <p v-if="charge.membership_status === 3" class="text-xs font-semibold text-red-600">Assinatura encerrada</p>
                            <p class="font-semibold text-zinc-800 break-words mt-0.5">{{ charge.customer?.name || 'Cliente removido' }}</p>
                            <p class="text-xs text-zinc-500 mt-0.5 break-words">{{ charge.plan }} · {{ charge.period }}</p>
                            <p v-if="charge.charged_at" class="text-xs text-zinc-600">Cobrança enviada em {{ charge.charged_at }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0 pt-3 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                            <a
                                v-if="charge.whatsapp_url"
                                :href="charge.whatsapp_url"
                                target="_blank"
                                rel="noopener"
                                @click="charged(charge)"
                                title="Cobrar pelo WhatsApp"
                                class="p-2 rounded-lg text-green-600 hover:bg-green-50 transition-colors"
                            >
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                                </svg>
                            </a>
                            <select
                                v-model.number="methods[charge.id]"
                                class="rounded-xl border border-zinc-300 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-teal-500 transition"
                            >
                                <option :value="undefined">Forma de pagamento</option>
                                <option v-for="method in paymentMethods" :key="method.value" :value="method.value">{{ method.label }}</option>
                            </select>
                            <button type="button" @click="pay(charge)" class="px-4 py-2 rounded-full text-xs font-semibold brand-solid transition-colors">
                                Confirmar pagamento
                            </button>
                        </div>
                    </div>
                </div>
                <p v-else class="text-sm text-zinc-500 surface-quiet px-4 py-3">Nenhuma mensalidade em aberto.</p>
            </section>

            <section v-if="charges.paid.length">
                <h2 class="text-sm font-bold text-zinc-800 mb-3">Pagas este mês</h2>
                <div class="space-y-2.5">
                    <div
                        v-for="charge in charges.paid"
                        :key="charge.id"
                        class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4 surface-row px-4 sm:px-5 py-3.5"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-zinc-800 break-words">{{ charge.customer?.name || 'Cliente removido' }} · {{ formatMoney(charge.amount) }}</p>
                            <p class="text-xs text-zinc-500 break-words">
                                {{ charge.plan }} · {{ charge.period }} · pago em {{ charge.paid_at }}<template v-if="charge.payment_method"> ({{ charge.payment_method.label }})</template>
                            </p>
                        </div>
                        <button type="button" @click="undo(charge)" class="self-start sm:self-auto px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 transition-colors shrink-0">
                            Desfazer
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </PanelLayout>
</template>
