<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import MetricCard from '@/Components/MetricCard.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import PhoneInput from '@/Components/PhoneInput.vue'
import PasswordInput from '@/Components/PasswordInput.vue'
import { formatMoney as money } from '@/format'
import PayoutsSection from './Billing/PayoutsSection.vue'
import PlanPixDialog from './Billing/PlanPixDialog.vue'
import ChargeDialog from './Billing/ChargeDialog.vue'
import { readableOn } from '@/contrast'

const props = defineProps({
    summary: { type: Object, required: true },
    tenants: { type: Array, default: () => [] },
    partners: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    costs: { type: Array, default: () => [] },
    options: { type: Object, required: true },
    pendingChanges: { type: Array, default: () => [] },
    sellers: { type: Object, default: () => ({}) },
    centralUrl: { type: String, default: '' },
    payouts: { type: Array, default: () => [] },
    commissionRange: { type: String, default: '' },
    referralEach: { type: Number, default: 10 },
})

const pixPlan = ref(null)
const chargeTenant = ref(null)

function pixState(pix) {
    if (!pix?.code && !pix?.qr_url) {
        return { label: 'falta', tone: 'text-amber-600' }
    }

    if (pix.amount !== null && pix.amount !== undefined && Math.abs(pix.amount - pix.expected) >= 0.01) {
        return { label: `com valor errado (${money(pix.amount)})`, tone: 'text-red-600' }
    }

    return { label: 'ok', tone: 'text-green-600' }
}

function chargeStatus(charge) {
    if (charge.free_by_referral && charge.paid && Number(charge.amount) === 0) {
        return 'grátis por indicação'
    }

    if (charge.free_by_referral) {
        return `${chargeStatusBase(charge)}, com um mês grátis por indicação`
    }

    return chargeStatusBase(charge)
}

function chargeStatusBase(charge) {
    if (charge.paid) {
        return `paga em ${charge.paid_at.slice(0, 10)}`
    }

    if (charge.overdue) {
        return `venceu em ${charge.due_on}, sem pagamento`
    }

    if (charge.due_today) {
        return 'vence hoje'
    }

    return `vence ${charge.due_on}${charge.charged_at ? ', cobrança enviada' : ''}`
}

function chargeTone(charge) {
    if (charge.paid) {
        return 'text-green-600'
    }

    return charge.overdue || charge.due_today ? 'text-red-600' : 'text-zinc-600'
}

function markChargePaid(charge) {
    router.post(`/admin/financeiro/mensalidades/${charge.id}/pago`, {}, { preserveScroll: true })
}

function markChargeUnpaid(charge) {
    if (!confirm('Voltar esta mensalidade para em aberto?')) {
        return
    }

    router.delete(`/admin/financeiro/mensalidades/${charge.id}/pago`, { preserveScroll: true })
}

function approveChange(id) {
    router.post(`/admin/financeiro/alteracoes/${id}/aprovar`, {}, { preserveScroll: true })
}

function rejectChange(id) {
    const note = prompt('Motivo da recusa (opcional):')

    if (note === null) {
        return
    }

    router.post(`/admin/financeiro/alteracoes/${id}/recusar`, { note }, { preserveScroll: true })
}

const tab = ref('overview')

const tabs = [
    { key: 'overview', label: 'Visão geral' },
    { key: 'subscriptions', label: 'Assinaturas' },
    { key: 'plans', label: 'Planos' },
    { key: 'partners', label: 'Parceiros' },
    { key: 'payouts', label: 'Repasses' },
    { key: 'costs', label: 'Custos' },
]


const planForm = useForm({
    name: '', description: '', price: null, referral_max_percent: 50,
    max_professionals: null, max_locations: null, active: true, sort_order: 0,
})

const editingPlan = ref(null)

function editPlan(plan) {
    editingPlan.value = plan.id
    planForm.clearErrors()
    planForm.name = plan.name
    planForm.description = plan.description || ''
    planForm.price = plan.price
    planForm.referral_max_percent = plan.referral_max_percent
    planForm.max_professionals = plan.max_professionals
    planForm.max_locations = plan.max_locations
    planForm.active = plan.active
    planForm.sort_order = plan.sort_order ?? 0
}

function cancelPlan() {
    editingPlan.value = null
    planForm.reset()
    planForm.clearErrors()
}

const partnerForm = useForm({ seller_name: '', seller_email: '', seller_phone: '', seller_password: '', name: '', email: '', phone: '', document: '', pix_key: '', pix_name: '', active: true })
const costForm = useForm({ name: '', category: '', amount: 0, recurrence: 1, active: true, notes: '' })

function submitPlan() {
    if (editingPlan.value) {
        planForm.put(`/admin/financeiro/planos/${editingPlan.value}`, {
            preserveScroll: true,
            onSuccess: () => cancelPlan(),
        })

        return
    }

    planForm.post('/admin/financeiro/planos', { preserveScroll: true, onSuccess: () => cancelPlan() })
}

function limitLabel(value) {
    return value === null || value === undefined ? 'ilimitado' : value
}

const editingPartner = ref(null)
const editingCost = ref(null)

function editPartner(partner) {
    editingPartner.value = partner.id
    partnerForm.clearErrors()
    partnerForm.name = partner.name
    partnerForm.email = partner.email || ''
    partnerForm.phone = partner.phone || ''
    partnerForm.document = partner.document || ''
    partnerForm.pix_key = partner.pix_key || ''
    partnerForm.pix_name = partner.pix_name || ''
    partnerForm.active = partner.active ?? true

    const seller = props.sellers?.[partner.id]
    partnerForm.seller_name = seller?.name || ''
    partnerForm.seller_email = seller?.email || ''
    partnerForm.seller_phone = seller?.phone || ''
    partnerForm.seller_password = ''
}

function cancelPartner() {
    editingPartner.value = null
    partnerForm.reset()
    partnerForm.clearErrors()
}

function submitPartner() {
    if (editingPartner.value) {
        partnerForm.put(`/admin/financeiro/parceiros/${editingPartner.value}`, {
            preserveScroll: true,
            onSuccess: () => cancelPartner(),
        })

        return
    }

    partnerForm.post('/admin/financeiro/parceiros', { preserveScroll: true, onSuccess: () => cancelPartner() })
}

function editCost(cost) {
    editingCost.value = cost.id
    costForm.clearErrors()
    costForm.name = cost.name
    costForm.category = cost.category || ''
    costForm.amount = cost.amount
    costForm.recurrence = cost.recurrence?.value ?? cost.recurrence
    costForm.active = cost.active ?? true
    costForm.notes = cost.notes || ''
}

function cancelCost() {
    editingCost.value = null
    costForm.reset()
    costForm.clearErrors()
}

function submitCost() {
    if (editingCost.value) {
        costForm.put(`/admin/financeiro/custos/${editingCost.value}`, {
            preserveScroll: true,
            onSuccess: () => cancelCost(),
        })

        return
    }

    costForm.post('/admin/financeiro/custos', { preserveScroll: true, onSuccess: () => cancelCost() })
}

function destroy(url, message) {
    if (confirm(message)) {
        router.delete(url, { preserveScroll: true })
    }
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
</script>

<template>
    <Head title="Financeiro" />

    <AdminLayout title="Financeiro" subtitle="Receita, comissões, custos e acessos">
        <HorizontalScroll class="mb-6 w-full sm:w-fit" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
            <button
                v-for="item in tabs"
                :key="item.key"
                type="button"
                @click="tab = item.key"
                class="px-3 sm:px-4 py-2 text-sm font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                :class="tab === item.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
            >
                {{ item.label }}
            </button>
        </HorizontalScroll>

        <section v-if="pendingChanges.length" class="surface p-5 sm:p-6 mb-6 ring-2 ring-amber-200">
            <h2 class="text-sm font-bold text-zinc-800 mb-1">
                Alterações aguardando você ({{ pendingChanges.length }})
            </h2>
            <p class="text-xs text-zinc-500 mb-5">
                Pedidas por vendedores. Nada muda na assinatura até você aprovar.
            </p>

            <div class="space-y-3">
                <div v-for="change in pendingChanges" :key="change.id" class="surface-quiet px-4 py-4">
                    <div class="flex flex-col sm:flex-row sm:items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-zinc-800 text-sm">{{ change.tenant.name }}</p>
                            <p class="text-xs text-zinc-400 mt-0.5">
                                {{ change.requested_by }} · {{ change.created_at }}
                            </p>

                            <ul class="mt-3 space-y-1">
                                <li v-for="(line, i) in change.lines" :key="i" class="text-xs text-zinc-600">
                                    <span class="font-semibold text-zinc-700">{{ line.label }}:</span>
                                    <span class="text-zinc-400 line-through">{{ line.from }}</span>
                                    <span class="mx-1">→</span>
                                    <span class="font-semibold text-zinc-800">{{ line.to }}</span>
                                </li>
                            </ul>
                        </div>

                        <div class="flex gap-2 shrink-0">
                            <button
                                type="button"
                                @click="approveChange(change.id)"
                                class="px-4 py-2 rounded-full bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold transition-colors"
                            >
                                Aprovar
                            </button>
                            <button
                                type="button"
                                @click="rejectChange(change.id)"
                                class="px-4 py-2 rounded-full bg-white ring-1 ring-zinc-200 text-zinc-600 hover:bg-zinc-50 text-xs font-semibold transition-colors"
                            >
                                Recusar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section v-show="tab === 'overview'" class="space-y-6">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <MetricCard label="Receita recorrente (MRR)" :value="money(summary.mrr)" tone="green" :hint="`${summary.active} assinatura(s) ativa(s)${summary.founder_free_count ? `, ${summary.founder_free_count} com mês grátis` : ''}`" />
                <MetricCard label="Projeção anual" :value="money(summary.arr)" />
                <MetricCard label="Ticket médio" :value="money(summary.average_ticket)" />
                <MetricCard label="Mês grátis" :value="summary.trial" hint="Ainda sem cobrança" />
            </div>

            <div class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Para onde vai a receita</h2>

                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-4 pb-3 border-b border-zinc-100">
                        <span class="text-sm font-semibold text-zinc-700">Receita bruta</span>
                        <span class="text-sm font-bold text-zinc-800">{{ money(summary.mrr) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <span class="text-sm text-zinc-500">Comissões de parceiros</span>
                        <span class="text-sm font-semibold text-red-500">− {{ money(summary.commissions) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <span class="text-sm text-zinc-500">Impostos (estimativa 9%)</span>
                        <span class="text-sm font-semibold text-red-500">− {{ money(summary.taxes) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <span class="text-sm text-zinc-500">Gateway de pagamento (3,5%)</span>
                        <span class="text-sm font-semibold text-red-500">− {{ money(summary.gateway) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-4 pb-3 border-b border-zinc-100">
                        <span class="text-sm text-zinc-500">Infraestrutura e ferramentas</span>
                        <span class="text-sm font-semibold text-red-500">− {{ money(summary.costs) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-4 pt-1">
                        <span class="text-sm font-bold text-zinc-800">Lucro líquido</span>
                        <span class="text-lg font-bold text-green-600">{{ money(summary.profit) }} <span class="text-xs font-semibold text-zinc-400">({{ summary.margin }}%)</span></span>
                    </div>
                </div>

                <p class="text-xs text-zinc-400 mt-4">
                    Custo de infraestrutura por cliente: {{ money(summary.cost_per_tenant) }}.
                    Impostos e gateway são estimativas — ajuste com seu contador.
                </p>
            </div>
        </section>

        <section v-show="tab === 'subscriptions'" class="space-y-6">
            <div class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Assinaturas</h2>
                <p class="text-xs text-zinc-500">
                    O plano de cada cliente é definido na própria tela do cliente, em
                    <Link href="/admin/tenants" class="font-semibold text-teal-700 hover:underline">Clientes</Link>.
                    Aqui você acompanha o resultado.
                </p>
            </div>

            <div class="space-y-2.5">
                <div
                    v-for="tenant in tenants"
                    :key="tenant.id"
                    class="flex items-center gap-3 sm:gap-4 surface-row px-4 sm:px-5 py-4"
                >
                    <div
                        class="w-11 h-11 rounded-xl flex items-center justify-center font-bold shrink-0"
                        :style="{ backgroundColor: tenant.primary_color, color: readableOn(tenant.primary_color) }"
                    >
                        {{ tenant.name.charAt(0).toUpperCase() }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <p class="font-semibold text-zinc-800 text-sm break-words">{{ tenant.name }}</p>
                            <StatusBadge
                                v-if="tenant.subscription"
                                :label="tenant.subscription.status.label"
                                :color="tenant.subscription.status.color"
                            />
                            <span v-else class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-700">Sem assinatura</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-zinc-100 text-zinc-500">{{ tenant.mode }}</span>
                        </div>
                        <p class="text-xs text-zinc-400 break-words">
                            {{ tenant.subscription?.plan || 'Nenhum plano' }}
                            <span v-if="tenant.subscription?.partner"> · vendido por {{ tenant.subscription.partner }}</span>
                            <span v-if="tenant.subscription?.started_on"> · desde {{ tenant.subscription.started_on }}</span>
                            <span v-if="tenant.subscription?.annual"> · anual, {{ money(tenant.subscription.charge) }} por ano</span>
                        </p>
                        <div v-if="tenant.subscription?.billing" class="flex items-center gap-x-3 gap-y-1 flex-wrap mt-1" data-charge-state>
                            <template v-if="tenant.subscription.billing.charge">
                                <p class="text-xs font-semibold break-words" :class="chargeTone(tenant.subscription.billing.charge)">
                                    {{ tenant.subscription.billing.charge.label }} · {{ money(tenant.subscription.billing.charge.amount) }} · {{ chargeStatus(tenant.subscription.billing.charge) }}
                                </p>
                                <button
                                    v-if="!tenant.subscription.billing.charge.paid"
                                    type="button"
                                    @click="markChargePaid(tenant.subscription.billing.charge)"
                                    class="px-2.5 py-1 rounded-lg bg-white border border-teal-300 text-xs font-semibold text-teal-700 hover:bg-teal-50"
                                    data-charge-paid
                                >
                                    Marcar como paga
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    @click="markChargeUnpaid(tenant.subscription.billing.charge)"
                                    class="px-2.5 py-1 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50"
                                >
                                    Desfazer
                                </button>
                            </template>
                            <p v-if="tenant.subscription.billing.free_until" class="text-xs font-semibold text-blue-600">
                                Grátis até {{ tenant.subscription.billing.free_until }}
                            </p>
                        </div>
                    </div>

                    <div v-if="tenant.subscription" class="hidden sm:flex gap-5 text-right shrink-0">
                        <div>
                            <p class="text-sm font-bold text-zinc-700">{{ money(tenant.subscription.price) }}</p>
                            <p class="text-[11px] text-zinc-400">{{ tenant.subscription.annual ? 'por mês (anual)' : 'cobrado' }}</p>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-amber-600">{{ money(tenant.subscription.commission) }}</p>
                            <p class="text-[11px] text-zinc-400">comissão</p>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-green-600">{{ money(tenant.subscription.net) }}</p>
                            <p class="text-[11px] text-zinc-400">líquido</p>
                        </div>
                    </div>

                    <button
                        v-if="tenant.subscription"
                        type="button"
                        @click="chargeTenant = tenant"
                        class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 shrink-0"
                        data-charge-open
                    >
                        Cobrar
                    </button>
                    <button
                        v-if="tenant.subscription"
                        type="button"
                        @click="destroy(`/admin/financeiro/assinaturas/${tenant.subscription.id}`, 'Remover esta assinatura?')"
                        class="p-2 rounded-lg text-zinc-300 hover:text-red-500 hover:bg-red-50 transition-colors shrink-0"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                        </svg>
                    </button>
                </div>
            </div>
        </section>

        <section v-show="tab === 'plans'" class="space-y-6">
            <form @submit.prevent="submitPlan" class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">
                    {{ editingPlan ? 'Editar plano' : 'Novo plano' }}
                </h2>
                <p class="text-xs text-zinc-500 mb-5">
                    Os limites valem para o que o cliente pode cadastrar. Em branco = ilimitado.
                </p>

                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <InputLabel value="Nome do plano" required />
                        <input v-model="planForm.name" placeholder="Essencial" :class="inputClass" />
                        <InputError :message="planForm.errors.name" />
                    </div>

                    <div>
                        <InputLabel value="Preço mensal" required />
                        <MoneyInput v-model="planForm.price" placeholder="99,90" />
                        <InputError :message="planForm.errors.price" />
                    </div>

                    <div>
                        <InputLabel value="Desconto máximo por indicação" required />
                        <NumberInput v-model="planForm.referral_max_percent" placeholder="20" suffix="%" :max-digits="3" />
                        <p class="text-xs text-zinc-500 mt-1.5">Cada indicação ativa dá {{ referralEach }}% de desconto a quem indicou, até este teto. A comissão do vendedor não é do plano: vem da faixa da carteira dele.</p>
                        <InputError :message="planForm.errors.referral_max_percent" />
                    </div>

                    <div>
                        <InputLabel value="Limite de profissionais" />
                        <NumberInput v-model="planForm.max_professionals" placeholder="Ilimitado" suffix="pessoas" :max-digits="3" />
                        <p class="text-xs text-zinc-500 mt-1.5">Conta profissionais e acessos de equipe sem profissional. O acesso de um profissional usa a vaga dele.</p>
                        <InputError :message="planForm.errors.max_professionals" />
                    </div>

                    <div>
                        <InputLabel value="Limite de unidades" />
                        <NumberInput v-model="planForm.max_locations" placeholder="Ilimitado" suffix="unidades" :max-digits="3" />
                        <InputError :message="planForm.errors.max_locations" />
                    </div>

                    <div>
                        <InputLabel value="Ordem de exibição" />
                        <NumberInput v-model="planForm.sort_order" placeholder="0" :max-digits="3" />
                        <p class="text-xs text-zinc-500 mt-1.5" data-order-hint>Na landing e nas listas, o menor número aparece primeiro (0 vem antes de 1). Com o mesmo número, o mais barato vem antes.</p>
                        <InputError :message="planForm.errors.sort_order" />
                    </div>

                    <div class="sm:col-span-2 lg:col-span-3">
                        <InputLabel value="Descrição" />
                        <input v-model="planForm.description" placeholder="O que esse plano entrega" :class="inputClass" />
                        <InputError :message="planForm.errors.description" />
                    </div>

                    <div class="sm:col-span-2 lg:col-span-3">
                        <StatusToggle v-model="planForm.active" />
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row gap-3 mt-6">
                    <button type="submit" :disabled="planForm.processing" class="px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors disabled:opacity-60">
                        {{ planForm.processing ? 'Salvando...' : (editingPlan ? 'Salvar alterações' : 'Criar plano') }}
                    </button>
                    <button v-if="editingPlan" type="button" @click="cancelPlan" class="px-5 py-2.5 bg-white text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 hover:bg-zinc-50 transition-colors">
                        Cancelar
                    </button>
                </div>
            </form>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="plan in plans" :key="plan.id" class="surface p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-bold text-zinc-800">{{ plan.name }}</p>
                            <p class="text-xs text-zinc-400 mt-0.5">{{ plan.subscribers }} assinante(s)</p>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            <button
                                type="button"
                                title="Editar plano"
                                @click="editPlan(plan)"
                                class="p-1.5 rounded-lg text-zinc-400 hover:text-teal-600 hover:bg-teal-50 transition-colors"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.9 3.6a2 2 0 0 1 2.8 2.8L7.5 18.6l-3.8 1 1-3.8L16.9 3.6Z" />
                                </svg>
                            </button>
                            <button
                                type="button"
                                title="Remover plano"
                                @click="destroy(`/admin/financeiro/planos/${plan.id}`, `Remover o plano ${plan.name}?`)"
                                class="p-1.5 rounded-lg text-zinc-300 hover:text-red-500 hover:bg-red-50 transition-colors"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <p class="text-2xl font-bold text-zinc-900 mt-3">{{ money(plan.price) }}<span class="text-xs font-semibold text-zinc-400">/mês</span></p>
                    <p v-if="plan.description" class="text-xs text-zinc-500 mt-1">{{ plan.description }}</p>

                    <div class="mt-4 pt-4 border-t border-zinc-100 grid grid-cols-2 gap-3">
                        <div>
                            <p class="text-sm font-bold text-amber-600">{{ commissionRange }}</p>
                            <p class="text-[11px] text-zinc-400">comissão, pela faixa do vendedor</p>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-zinc-700">até {{ plan.referral_max_percent }}%</p>
                            <p class="text-[11px] text-zinc-400">desconto por indicação</p>
                        </div>
                    </div>

                    <div class="mt-3 pt-3 border-t border-zinc-100 flex flex-wrap gap-x-4 gap-y-1">
                        <p class="text-[11px] text-zinc-500">
                            Profissionais: <span class="font-semibold text-zinc-700">{{ limitLabel(plan.max_professionals) }}</span>
                        </p>
                        <p class="text-[11px] text-zinc-500">
                            Unidades: <span class="font-semibold text-zinc-700">{{ limitLabel(plan.max_locations) }}</span>
                        </p>
                    </div>

                    <div class="mt-3 pt-3 border-t border-zinc-100 flex flex-wrap items-center gap-2">
                        <p class="text-[11px] text-zinc-500 flex-1 min-w-0">
                            Anual: <span class="font-semibold text-zinc-700">{{ money(plan.annual_total) }}</span> ·
                            Pix: <span class="font-semibold" :class="pixState(plan.pix?.monthly).tone">mensal {{ pixState(plan.pix?.monthly).label }}</span>,
                            <span class="font-semibold" :class="pixState(plan.pix?.annual).tone">anual {{ pixState(plan.pix?.annual).label }}</span>
                        </p>
                        <button type="button" @click="pixPlan = plan" class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50" data-plan-pix>
                            Pix de cobrança
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <section v-show="tab === 'payouts'">
            <PayoutsSection :payouts="payouts" />
        </section>

        <PlanPixDialog v-if="pixPlan" :plan="pixPlan" @close="pixPlan = null" />
        <ChargeDialog v-if="chargeTenant" :tenant="chargeTenant" :plans="plans" @close="chargeTenant = null" />

        <section v-show="tab === 'partners'" class="space-y-6">
            <form @submit.prevent="submitPartner" class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">
                    {{ editingPartner ? 'Editar parceiro' : 'Novo parceiro' }}
                </h2>
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <InputLabel value="Nome" required />
                        <input v-model="partnerForm.name" placeholder="Maria Souza" :class="inputClass" />
                        <InputError :message="partnerForm.errors.name" />
                    </div>
                    <div>
                        <InputLabel value="E-mail" />
                        <input v-model="partnerForm.email" type="email" placeholder="maria@exemplo.com.br" :class="inputClass" />
                        <InputError :message="partnerForm.errors.email" />
                    </div>
                    <div>
                        <InputLabel value="Telefone" />
                        <PhoneInput v-model="partnerForm.phone" />
                        <InputError :message="partnerForm.errors.phone" />
                    </div>
                    <div>
                        <InputLabel value="CPF ou CNPJ" />
                        <input v-model="partnerForm.document" placeholder="000.000.000-00" :class="inputClass" />
                        <InputError :message="partnerForm.errors.document" />
                    </div>
                    <div>
                        <InputLabel value="Chave Pix" />
                        <input v-model="partnerForm.pix_key" placeholder="CPF, e-mail, telefone ou aleatória" :class="inputClass" />
                        <InputError :message="partnerForm.errors.pix_key" />
                    </div>
                    <div>
                        <InputLabel value="Titular do Pix" />
                        <input v-model="partnerForm.pix_name" placeholder="Como aparece no banco" :class="inputClass" />
                        <InputError :message="partnerForm.errors.pix_name" />
                    </div>
                </div>

                <div class="surface-quiet mt-6 p-5">
                    <p class="font-semibold text-zinc-800 text-sm">Acesso do vendedor</p>
                    <p class="text-xs text-zinc-500 mt-1 leading-relaxed">
                        Cria um login que cadastra clientes e acompanha as próprias comissões, sem enxergar o
                        Financeiro, os Relatórios nem a carteira dos outros. Deixe em branco se este parceiro não
                        precisa entrar no sistema.
                    </p>

                    <div class="grid gap-4 sm:grid-cols-2 mt-4">
                        <div>
                            <InputLabel value="Nome de quem vende" />
                            <input v-model="partnerForm.seller_name" placeholder="Joana Vendas" :class="inputClass" />
                            <InputError :message="partnerForm.errors.seller_name" />
                        </div>
                        <div>
                            <InputLabel value="Telefone do acesso" />
                            <PhoneInput v-model="partnerForm.seller_phone" />
                            <InputError :message="partnerForm.errors.seller_phone" />
                        </div>
                        <div>
                            <InputLabel value="E-mail do acesso (opcional)" />
                            <input v-model="partnerForm.seller_email" type="email" placeholder="joana@email.com" :class="inputClass" />
                            <InputError :message="partnerForm.errors.seller_email" />
                        </div>
                        <div>
                            <InputLabel :value="editingPartner ? 'Nova senha (em branco mantém)' : 'Senha do primeiro acesso'" />
                            <PasswordInput v-model="partnerForm.seller_password" autocomplete="new-password" />
                            <InputError :message="partnerForm.errors.seller_password" />
                        </div>
                    </div>

                    <p class="text-xs text-zinc-500 mt-3">
                        Ele entra em <span class="font-semibold text-zinc-700">{{ centralUrl }}/login</span>
                        com o telefone ou o e-mail.
                    </p>
                </div>
                <div class="flex flex-col sm:flex-row gap-3 mt-6">
                    <button type="submit" :disabled="partnerForm.processing" class="px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors disabled:opacity-60">
                        {{ partnerForm.processing ? 'Salvando...' : (editingPartner ? 'Salvar alterações' : 'Cadastrar') }}
                    </button>
                    <button v-if="editingPartner" type="button" @click="cancelPartner" class="px-5 py-2.5 bg-white text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 hover:bg-zinc-50 transition-colors">
                        Cancelar
                    </button>
                </div>
            </form>

            <div class="space-y-2.5">
                <div v-for="partner in partners" :key="partner.id" class="flex flex-wrap sm:flex-nowrap items-center gap-x-3 sm:gap-x-4 gap-y-2 surface-row px-4 sm:px-5 py-4">
                    <div class="w-11 h-11 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center font-bold shrink-0">
                        {{ partner.name.charAt(0).toUpperCase() }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-zinc-800 text-sm break-words">{{ partner.name }}</p>
                        <p class="text-xs text-zinc-400 break-all">{{ partner.email || 'Sem e-mail' }}</p>
                        <p class="text-xs text-zinc-400">{{ partner.phone || 'Sem telefone' }}</p>
                    </div>
                    <div class="flex gap-5 text-left sm:text-right shrink-0 max-sm:order-last max-sm:w-full max-sm:pt-2 max-sm:border-t max-sm:border-zinc-100">
                        <div>
                            <p class="text-sm font-bold text-zinc-700">{{ partner.clients }}</p>
                            <p class="text-[11px] text-zinc-400">clientes</p>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-amber-600">{{ money(partner.commission) }}</p>
                            <p class="text-[11px] text-zinc-400">comissão/mês</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        title="Editar parceiro"
                        @click="editPartner(partner)"
                        class="p-2 rounded-lg text-zinc-400 hover:text-teal-600 hover:bg-teal-50 transition-colors shrink-0"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.9 3.6a2 2 0 0 1 2.8 2.8L7.5 18.6l-3.8 1 1-3.8L16.9 3.6Z" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        title="Remover parceiro"
                        @click="destroy(`/admin/financeiro/parceiros/${partner.id}`, `Remover ${partner.name}?`)"
                        class="p-2 rounded-lg text-zinc-300 hover:text-red-500 hover:bg-red-50 transition-colors shrink-0"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                        </svg>
                    </button>
                </div>
            </div>
        </section>

        <section v-show="tab === 'costs'" class="space-y-6">
            <form @submit.prevent="submitCost" class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">
                    {{ editingCost ? 'Editar custo' : 'Novo custo' }}
                </h2>
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <InputLabel value="Nome" required />
                        <input v-model="costForm.name" placeholder="Servidor na Magalu Cloud" :class="inputClass" />
                        <InputError :message="costForm.errors.name" />
                    </div>
                    <div>
                        <InputLabel value="Categoria" />
                        <input v-model="costForm.category" placeholder="Infraestrutura" :class="inputClass" />
                        <InputError :message="costForm.errors.category" />
                    </div>
                    <div>
                        <InputLabel value="Valor" required />
                        <MoneyInput v-model="costForm.amount" placeholder="79,99" />
                        <InputError :message="costForm.errors.amount" />
                    </div>
                    <div>
                        <InputLabel value="Recorrência" required />
                        <select v-model.number="costForm.recurrence" :class="inputClass">
                            <option v-for="r in options.recurrences" :key="r.value" :value="r.value">{{ r.label }}</option>
                        </select>
                        <InputError :message="costForm.errors.recurrence" />
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row gap-3 mt-6">
                    <button type="submit" :disabled="costForm.processing" class="px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors disabled:opacity-60">
                        {{ costForm.processing ? 'Salvando...' : (editingCost ? 'Salvar alterações' : 'Registrar custo') }}
                    </button>
                    <button v-if="editingCost" type="button" @click="cancelCost" class="px-5 py-2.5 bg-white text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 hover:bg-zinc-50 transition-colors">
                        Cancelar
                    </button>
                </div>
            </form>

            <div class="space-y-2.5">
                <div v-for="cost in costs" :key="cost.id" class="flex flex-wrap sm:flex-nowrap items-center gap-x-3 sm:gap-x-4 gap-y-2 surface-row px-4 sm:px-5 py-4">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-zinc-800 text-sm break-words">{{ cost.name }}</p>
                        <p class="text-xs text-zinc-400 break-words">{{ cost.category || 'Sem categoria' }} · {{ cost.recurrence.label }}</p>
                    </div>
                    <div class="flex gap-5 text-left sm:text-right shrink-0 max-sm:order-last max-sm:w-full max-sm:pt-2 max-sm:border-t max-sm:border-zinc-100">
                        <div>
                            <p class="text-sm font-bold text-zinc-700">{{ money(cost.amount) }}</p>
                            <p class="text-[11px] text-zinc-400">valor</p>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-red-500">{{ money(cost.monthly) }}</p>
                            <p class="text-[11px] text-zinc-400">por mês</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        title="Editar custo"
                        @click="editCost(cost)"
                        class="p-2 rounded-lg text-zinc-400 hover:text-teal-600 hover:bg-teal-50 transition-colors shrink-0"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.9 3.6a2 2 0 0 1 2.8 2.8L7.5 18.6l-3.8 1 1-3.8L16.9 3.6Z" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        title="Remover custo"
                        @click="destroy(`/admin/financeiro/custos/${cost.id}`, `Remover ${cost.name}?`)"
                        class="p-2 rounded-lg text-zinc-300 hover:text-red-500 hover:bg-red-50 transition-colors shrink-0"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                        </svg>
                    </button>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
