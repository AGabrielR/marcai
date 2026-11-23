<script setup>
import { computed, watch } from 'vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import PasswordInput from '@/Components/PasswordInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import PhoneInput from '@/Components/PhoneInput.vue'
import ColorPicker from '@/Components/ColorPicker.vue'
import ColorSwap from '@/Components/ColorSwap.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import { formatMoney as money } from '@/format'
import { readableOn } from '@/contrast'

const props = defineProps({
    form: { type: Object, required: true },
    centralDomain: { type: String, default: 'localhost' },
    tenantPort: { type: [String, Number], default: 8080 },
    isEdit: { type: Boolean, default: false },
    referral: { type: Object, default: null },
    modes: { type: Array, default: () => [] },
    timezones: {
        type: Array,
        default: () => [
            'America/Sao_Paulo',
            'America/Bahia',
            'America/Fortaleza',
            'America/Manaus',
            'America/Cuiaba',
            'America/Belem',
            'America/Recife',
            'America/Rio_Branco',
        ],
    },
    billing: { type: Object, default: () => ({ plans: [], partners: [], statuses: [] }) },
    quota: { type: Object, default: null },
    countedPartnerId: { type: Number, default: null },
})

const selectedPlan = computed(() => props.billing.plans.find((item) => item.id === props.form.plan_id) || null)

const isAnnual = computed(() => Number(props.form.subscription_cycle) === 2)

const tablePrice = computed(() => {
    if (!selectedPlan.value) {
        return null
    }

    return isAnnual.value ? selectedPlan.value.annual_monthly : selectedPlan.value.price
})

const annualCharge = computed(() => Math.round(Number(props.form.subscription_price || 0) * 12))

function applyPlan(planId) {
    props.form.plan_id = planId

    const plan = props.billing.plans.find((item) => item.id === planId)

    if (plan) {
        props.form.subscription_price = isAnnual.value ? plan.annual_monthly : plan.price
    }
}

function applyCycle(cycle) {
    props.form.subscription_cycle = cycle

    if (selectedPlan.value) {
        props.form.subscription_price = Number(cycle) === 2 ? selectedPlan.value.annual_monthly : selectedPlan.value.price
    }
}

function limitLabel(value) {
    return value === null || value === undefined ? 'ilimitado' : value
}

function countLabel(value, one, many, unlimited) {
    if (value === null || value === undefined) {
        return unlimited
    }

    return value === 1 ? `1 ${one}` : `${value} ${many}`
}

const isSeller = computed(() => props.billing.seller_partner_id !== null && props.billing.seller_partner_id !== undefined)

const salesPartner = computed(() => {
    const id = isSeller.value ? props.billing.seller_partner_id : props.form.partner_id

    return props.billing.partners.find((item) => item.id === id) || null
})

const selectedStatus = computed(() => props.billing.statuses.find((item) => item.value === props.form.subscription_status) || null)

const commissionPreview = computed(() => {
    const partner = salesPartner.value

    if (!partner?.commission) {
        return null
    }

    const outlook = partner.commission
    const alreadyCounted = props.countedPartnerId === partner.id
    const percent = alreadyCounted ? outlook.percent : outlook.next_percent
    const discount = props.form.subscription_founder ? 0 : Number(props.referral?.percent || 0)
    const paid = Math.round(Number(props.form.subscription_price || 0) * (100 - discount)) / 100

    return {
        percent,
        tier: alreadyCounted ? outlook.tier : outlook.next_tier,
        paid,
        discount,
        amount: Math.round(paid * percent) / 100,
        billable: Boolean(selectedStatus.value?.billable),
    }
})

function percentLabel(value) {
    return `${Number(value).toLocaleString('pt-BR')}%`
}


function slugify(value) {
    return (value || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
}

watch(
    () => props.form.name,
    (value) => {
        if (!props.isEdit) {
            props.form.slug = slugify(value)
        }
    }
)

const previewUrl = computed(() => {
    const port = Number(props.tenantPort)
    const suffix = port === 80 || port === 443 ? '' : `:${props.tenantPort}`

    return `http://${props.form.slug || 'subdominio'}.${props.centralDomain}${suffix}`
})

const intervalOptions = [10, 15, 20, 30, 45, 60, 90, 120]
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Dados do cliente</h2>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome do cliente" required />
                        <TextInput v-model="form.name" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div>
                        <InputLabel value="Subdomínio" required />
                        <TextInput v-model="form.slug" />
                        <p class="text-xs text-zinc-500 mt-1.5">{{ previewUrl }}</p>
                        <InputError :message="form.errors.slug" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="O que este cliente vende" required />
                        <div class="grid gap-2.5 sm:grid-cols-2">
                            <button
                                v-for="option in modes"
                                :key="option.value"
                                type="button"
                                @click="form.mode = option.value"
                                class="text-left px-4 py-3 rounded-xl border transition-all"
                                :class="form.mode === option.value
                                    ? 'border-teal-600 bg-teal-50'
                                    : 'bg-white border-zinc-300 hover:border-zinc-400'"
                            >
                                <span class="block text-sm font-semibold" :class="form.mode === option.value ? 'text-teal-700' : 'text-zinc-700'">
                                    {{ option.label }}
                                </span>
                                <span class="block text-xs text-zinc-500 mt-0.5">{{ option.description }}</span>
                            </button>
                        </div>
                        <InputError :message="form.errors.mode" />
                    </div>

                    <template v-if="form.mode === 2">
                        <div>
                            <InputLabel value="Faz entrega?" />
                            <button
                                type="button"
                                @click="form.delivery_enabled = !form.delivery_enabled"
                                class="flex items-center gap-3 px-4 py-2.5 rounded-xl border transition-all w-full"
                                :class="form.delivery_enabled ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                            >
                                <div class="w-10 h-6 rounded-full transition-colors relative" :class="form.delivery_enabled ? 'bg-green-500' : 'bg-zinc-300'">
                                    <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="form.delivery_enabled ? 'left-5' : 'left-1'" />
                                </div>
                                <span class="text-sm font-medium">{{ form.delivery_enabled ? 'Retirada e entrega' : 'Só retirada' }}</span>
                            </button>
                            <InputError :message="form.errors.delivery_enabled" />
                        </div>

                        <div v-if="form.delivery_enabled">
                            <InputLabel value="Taxa de entrega (R$)" />
                            <MoneyInput v-model="form.delivery_fee" />
                            <InputError :message="form.errors.delivery_fee" />
                        </div>
                    </template>

                    <div>
                        <InputLabel value="Segmento" />
                        <TextInput v-model="form.segment" />
                        <InputError :message="form.errors.segment" />
                    </div>

                    <div>
                        <InputLabel value="E-mail de contato" />
                        <TextInput v-model="form.email" type="email" />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div>
                        <InputLabel value="Telefone" />
                        <PhoneInput v-model="form.phone" />
                        <InputError :message="form.errors.phone" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Endereço" />
                        <TextInput v-model="form.address" />
                        <InputError :message="form.errors.address" />
                    </div>
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Regras da agenda</h2>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <InputLabel value="Intervalo entre agendamentos" required />
                        <select
                            v-model.number="form.slot_interval_minutes"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="option in intervalOptions" :key="option" :value="option">{{ option }} minutos</option>
                        </select>
                        <InputError :message="form.errors.slot_interval_minutes" />
                    </div>

                    <div>
                        <InputLabel value="Fuso horário" required />
                        <select
                            v-model="form.timezone"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="zone in timezones" :key="zone" :value="zone">{{ zone }}</option>
                        </select>
                        <InputError :message="form.errors.timezone" />
                    </div>

                    <div>
                        <InputLabel value="Antecedência mínima (minutos)" required />
                        <NumberInput v-model="form.min_notice_minutes" placeholder="30" suffix="minutos" />
                        <InputError :message="form.errors.min_notice_minutes" />
                    </div>

                    <div>
                        <InputLabel value="Agendar com até (dias)" required />
                        <NumberInput v-model="form.max_advance_days" placeholder="60" suffix="dias" />
                        <InputError :message="form.errors.max_advance_days" />
                    </div>

                    <div>
                        <InputLabel value="Avisar antes do atendimento (minutos)" />
                        <NumberInput v-model="form.reminder_minutes_before" placeholder="20" suffix="minutos" />
                        <InputError :message="form.errors.reminder_minutes_before" />
                    </div>
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Plano contratado</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    O plano define quantas pessoas a equipe pode ter e quantas unidades este cliente pode cadastrar.
                </p>

                <div class="grid gap-2.5 sm:grid-cols-3 mb-5">
                    <button
                        v-for="plan in billing.plans"
                        :key="plan.id"
                        type="button"
                        @click="applyPlan(plan.id)"
                        class="text-left px-4 py-3 rounded-xl border transition-all"
                        :class="form.plan_id === plan.id ? 'border-teal-600 bg-teal-50' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                    >
                        <span class="block text-sm font-semibold" :class="form.plan_id === plan.id ? 'text-teal-700' : 'text-zinc-700'">
                            {{ plan.name }}
                        </span>
                        <span class="block text-lg font-bold text-zinc-900 mt-0.5">{{ money(plan.price) }}</span>
                        <span class="block text-[11px] text-zinc-500 mt-1">
                            {{ countLabel(plan.max_professionals, 'pessoa', 'pessoas', 'Pessoas ilimitadas') }} · {{ countLabel(plan.max_locations, 'unidade', 'unidades', 'unidades ilimitadas') }}
                        </span>
                    </button>
                </div>

                <div v-if="form.plan_id" class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <InputLabel value="Situação da assinatura" />
                        <select
                            v-model.number="form.subscription_status"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="status in billing.statuses" :key="status.value" :value="status.value">
                                {{ status.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.subscription_status" />
                    </div>

                    <div v-if="!isSeller">
                        <InputLabel value="Vendido por" />
                        <select
                            v-model="form.partner_id"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option :value="null">Venda direta (sem comissão)</option>
                            <option v-for="partner in billing.partners" :key="partner.id" :value="partner.id">
                                {{ partner.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.partner_id" />
                    </div>

                    <div>
                        <InputLabel value="Ciclo de cobrança" />
                        <div class="flex gap-1 bg-zinc-100 p-1 rounded-xl w-fit" data-billing-cycle>
                            <button
                                v-for="cycle in billing.cycles || []"
                                :key="cycle.value"
                                type="button"
                                @click="applyCycle(cycle.value)"
                                class="px-4 py-2 text-sm font-semibold rounded-lg transition-all"
                                :class="Number(form.subscription_cycle) === cycle.value ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                            >
                                {{ cycle.label }}
                            </button>
                        </div>
                        <p v-if="isAnnual" class="text-xs text-zinc-500 mt-1.5">Paga 10 meses e usa 12, cobrado de uma vez.</p>
                        <InputError :message="form.errors.subscription_cycle" />
                    </div>

                    <div>
                        <InputLabel :value="isAnnual ? 'Valor por mês no anual (R$)' : 'Mensalidade cobrada (R$)'" />
                        <MoneyInput v-model="form.subscription_price" />
                        <p v-if="isAnnual" class="text-xs text-zinc-500 mt-1.5">Cobrança anual: {{ money(annualCharge) }}</p>
                        <p v-if="tablePrice !== null && form.subscription_price < tablePrice" class="text-xs text-amber-600 mt-1.5">
                            Abaixo da tabela ({{ money(tablePrice) }}). Só faça isso em venda direta.
                        </p>
                        <InputError :message="form.errors.subscription_price" />
                    </div>

                    <div>
                        <InputLabel value="Início da assinatura" />
                        <TextInput v-model="form.started_on" type="date" />
                        <InputError :message="form.errors.started_on" />
                    </div>

                    <div v-if="Number(form.subscription_status) === 1 || form.subscription_trial_ends_on" data-free-month>
                        <InputLabel value="Grátis até" />
                        <TextInput v-model="form.subscription_trial_ends_on" type="date" :disabled="isSeller && isEdit" />
                        <p class="text-xs text-zinc-500 mt-1.5">
                            {{ form.subscription_trial_ends_on ? '' : 'Em branco: um mês depois do início (primeiro mês grátis). ' }}A mensalidade vence todo dia 10; a primeira vence no dia 10 seguinte ao fim do mês grátis.
                        </p>
                        <InputError :message="form.errors.subscription_trial_ends_on" />
                    </div>

                    <div class="sm:col-span-2 surface-sunken border-0 px-4 py-3.5" data-commission-preview>
                        <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">
                            {{ isSeller ? 'Sua comissão' : 'Comissão do vendedor' }}
                        </p>
                        <p v-if="form.is_demo" class="text-sm text-zinc-600 mt-1">Cliente de demonstração não gera comissão.</p>
                        <p v-else-if="!commissionPreview" class="text-sm text-zinc-600 mt-1">Venda direta: sem comissão.</p>
                        <template v-else>
                            <p class="text-lg font-bold text-zinc-900 mt-1">
                                {{ money(commissionPreview.billable ? commissionPreview.amount : 0) }}
                                <span class="text-sm font-medium text-zinc-500">por mês</span>
                            </p>
                            <p v-if="commissionPreview.billable" class="text-xs text-zinc-500 mt-1">
                                {{ percentLabel(commissionPreview.percent) }}<template v-if="commissionPreview.tier">, faixa {{ commissionPreview.tier }},</template>
                                sobre {{ money(commissionPreview.paid) }}<template v-if="commissionPreview.discount"> (já com o desconto de indicação)</template>.
                            </p>
                            <p v-else class="text-xs text-zinc-500 mt-1">
                                <template v-if="Number(form.subscription_status) === 1">Nada no mês grátis. A partir da primeira mensalidade paga:</template>
                                <template v-else>Nada enquanto a assinatura estiver {{ (selectedStatus?.label || '').toLowerCase() }}. Quando ficar ativa:</template>
                                {{ money(commissionPreview.amount) }} por mês ({{ percentLabel(commissionPreview.percent) }}<template v-if="commissionPreview.tier">, faixa {{ commissionPreview.tier }}</template>).
                            </p>
                            <p class="text-xs text-zinc-400 mt-1">
                                A faixa vale para {{ isSeller ? 'toda a sua carteira' : `toda a carteira de ${salesPartner.name}` }} e muda quando ela cresce ou diminui.
                            </p>
                        </template>
                    </div>
                </div>

                <div v-if="quota" class="mt-5 surface-sunken border-0 p-4">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Uso atual</p>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm font-bold text-zinc-800">
                                {{ quota.professionals.used }} / {{ limitLabel(quota.professionals.limit) }}
                            </p>
                            <p class="text-xs text-zinc-500">pessoas no plano ({{ quota.professionals.professionals ?? 0 }} profissionais + {{ quota.professionals.reception ?? 0 }} recepção)</p>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-zinc-800">
                                {{ quota.locations.used }} / {{ limitLabel(quota.locations.limit) }}
                            </p>
                            <p class="text-xs text-zinc-500">unidades cadastradas</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Acesso do responsável</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    {{ isEdit ? 'Preencha a senha apenas se quiser alterá-la.' : 'Esse será o login do painel do cliente.' }}
                </p>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <InputLabel value="Nome do responsável" :required="!isEdit" />
                        <TextInput v-model="form.owner_name" />
                        <InputError :message="form.errors.owner_name" />
                    </div>

                    <div>
                        <InputLabel value="E-mail de acesso" />
                        <TextInput v-model="form.owner_email" type="email" />
                        <InputError :message="form.errors.owner_email" />
                    </div>

                    <div>
                        <InputLabel value="Telefone de acesso" />
                        <PhoneInput v-model="form.owner_phone" />
                        <p class="text-xs text-zinc-500 mt-2">
                            Serve como login, no lugar do e-mail. Informe pelo menos um dos dois.
                        </p>
                        <InputError :message="form.errors.owner_phone" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Senha" :required="!isEdit" />
                        <PasswordInput v-model="form.owner_password" autocomplete="new-password" />
                        <InputError :message="form.errors.owner_password" />
                    </div>
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Situação</h2>
                <StatusToggle v-if="!isSeller" v-model="form.active" />
                <p v-else class="text-sm text-zinc-600">
                    {{ form.active ? 'Ativo' : 'Inativo' }}<template v-if="isEdit">. Para ativar ou inativar, peça pela lista de clientes: a mudança passa pela aprovação.</template>
                </p>

                <div v-if="!isSeller" class="mt-5 pt-5 border-t border-zinc-100">
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input
                            type="checkbox"
                            :checked="form.is_demo"
                            @change="form.is_demo = $event.target.checked"
                            class="mt-0.5 w-4 h-4 rounded border-zinc-300 text-teal-600 focus:ring-teal-500"
                        />
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-zinc-800">Cliente de demonstração</span>
                            <span class="block text-xs text-zinc-500 mt-0.5">
                                Fica de fora do faturamento, dos relatórios e do MRR. Use para apresentar o
                                sistema sem sujar os seus números.
                            </span>
                        </span>
                    </label>
                    <InputError :message="form.errors.is_demo" />
                </div>

                <div v-if="!isSeller && form.plan_id" class="mt-5 pt-5 border-t border-zinc-100" data-founder>
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input
                            type="checkbox"
                            :checked="form.subscription_founder"
                            @change="form.subscription_founder = $event.target.checked"
                            class="mt-0.5 w-4 h-4 rounded border-zinc-300 text-teal-600 focus:ring-teal-500"
                        />
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-zinc-800">Cliente fundador</span>
                            <span class="block text-xs text-zinc-500 mt-0.5">
                                Cada indicação que pagar a primeira mensalidade vale a próxima mensalidade grátis, no lugar
                                do desconto de {{ billing.referral_rules?.percent_each || 10 }}%. No anual, um mês sai do valor da anuidade.
                            </span>
                        </span>
                    </label>
                    <InputError :message="form.errors.subscription_founder" />
                </div>

                <div v-if="!isSeller || !isEdit" class="mt-5 pt-5 border-t border-zinc-100">
                    <InputLabel value="Indicado por" />
                    <select
                        v-model="form.referred_by_id"
                        class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                    >
                        <option :value="null">Ninguém — veio direto</option>
                        <option v-for="item in billing.referrers || []" :key="item.id" :value="item.id">
                            {{ item.name }}
                        </option>
                    </select>
                    <p class="text-xs text-zinc-500 mt-2">
                        Quem indicou ganha {{ billing.referral_rules?.percent_each || 10 }}% de desconto por
                        indicação ativa, até o teto do plano dele<template v-if="billing.referral_rules?.caps?.length">:
                        {{ billing.referral_rules.caps.map((cap) => `${cap.name} ${cap.max}%`).join(', ') }}</template>.
                        Se for cliente fundador, ganha uma mensalidade grátis por indicação.
                    </p>
                    <InputError :message="form.errors.referred_by_id" />
                </div>

                <div v-if="isEdit && referral?.founder && (referral.referrals > 0 || referral.free_earned > 0)" class="mt-5 surface-sunken border-0 px-4 py-3" data-founder-referrals>
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Indicações deste cliente</p>
                    <p class="text-sm font-bold text-zinc-800 mt-1">
                        {{ referral.free_earned }} {{ referral.free_earned === 1 ? 'mensalidade grátis ganha' : 'mensalidades grátis ganhas' }}
                    </p>
                    <p class="text-xs text-zinc-500 mt-1">
                        {{ referral.free_used }} já {{ referral.free_used === 1 ? 'usada' : 'usadas' }}.<template v-if="referral.free_left > 0"> A próxima mensalidade sai grátis.</template>
                    </p>
                </div>

                <div v-else-if="isEdit && referral && !referral.founder && referral.referrals > 0" class="mt-5 surface-sunken border-0 px-4 py-3">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Indicações deste cliente</p>
                    <p class="text-sm font-bold text-zinc-800 mt-1">
                        {{ referral.referrals }} ativa(s) · {{ referral.percent }}% de desconto
                    </p>
                    <p class="text-xs text-zinc-500 mt-1">
                        Paga {{ money(referral.price_after) }} em vez de
                        {{ money(referral.price_after + referral.discount) }}.
                        <template v-if="referral.missing_to_max > 0">
                            Faltam {{ referral.missing_to_max }} para o teto.
                        </template>
                        <template v-else>Já está no teto.</template>
                    </p>
                </div>
            </section>

            <section class="surface p-5 sm:p-6 space-y-5">
                <h2 class="text-sm font-bold text-zinc-800">Identidade visual</h2>

                <div>
                    <InputLabel value="Cor principal" required />
                    <ColorPicker v-model="form.primary_color" />
                    <InputError :message="form.errors.primary_color" />
                </div>

                <ColorSwap
                    v-model:primary="form.primary_color"
                    v-model:secondary="form.secondary_color"
                />

                <div>
                    <InputLabel value="Cor secundária" required />
                    <ColorPicker v-model="form.secondary_color" />
                    <InputError :message="form.errors.secondary_color" />
                </div>

                <div class="surface-sunken border-0 p-4">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <div class="flex items-center gap-3">
                        <div
                            class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0"
                            :style="{ backgroundColor: form.primary_color || '#a1a1aa', color: readableOn(form.primary_color || '#a1a1aa') }"
                        >
                            <span v-if="form.name">{{ form.name.charAt(0).toUpperCase() }}</span>
                            <span v-else>?</span>
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-zinc-800 text-sm break-words">{{ form.name || 'Nome do cliente' }}</p>
                            <p class="text-xs text-zinc-500 break-words">{{ form.segment || 'Sem segmento' }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
