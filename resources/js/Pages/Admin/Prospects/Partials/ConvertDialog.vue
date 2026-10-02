<script setup>
import { useForm } from '@inertiajs/vue3'
import Dialog from './Dialog.vue'
import InputError from '@/Components/InputError.vue'
import { formatMoney } from '@/format'

const props = defineProps({
    prospect: { type: Object, required: true },
    billing: { type: Object, required: true },
})

defineEmits(['close'])

const form = useForm({
    plan_id: props.billing.plans[0]?.id || null,
    partner_id: null,
    subscription_status: props.billing.statuses[0]?.value || 1,
    subscription_cycle: 1,
})

function planLabel(plan) {
    return form.subscription_cycle === 2
        ? `${plan.name} · ${formatMoney(plan.annual_monthly)}/mês no anual (${formatMoney(Math.round(plan.annual_monthly * 12))} por ano)`
        : `${plan.name} · ${formatMoney(plan.price)}/mês`
}

function submit() {
    form.post(`/admin/prospeccao/${props.prospect.id}/converter`)
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
</script>

<template>
    <Dialog title="Tornar cliente" :subtitle="prospect.name" @close="$emit('close')">
        <form @submit.prevent="submit" class="space-y-4">
            <p class="text-sm text-zinc-600">
                <template v-if="prospect.demo">A página de demonstração vira a página de verdade, no mesmo endereço, e deixa de vencer.</template>
                <template v-else>O sistema cria a página dele agora, com os serviços de exemplo do segmento.</template>
                Depois você cria o acesso do dono e ajusta serviços e horários.
            </p>

            <div>
                <label class="block text-sm font-semibold text-zinc-700 mb-1">Ciclo</label>
                <select v-model.number="form.subscription_cycle" :class="inputClass">
                    <option v-for="cycle in billing.cycles" :key="cycle.value" :value="cycle.value">
                        {{ cycle.value === 2 ? 'Anual (paga 10 meses, usa 12)' : cycle.label }}
                    </option>
                </select>
                <InputError :message="form.errors.subscription_cycle" />
            </div>

            <div>
                <label class="block text-sm font-semibold text-zinc-700 mb-1">Plano</label>
                <select v-model="form.plan_id" :class="inputClass">
                    <option v-for="plan in billing.plans" :key="plan.id" :value="plan.id">{{ planLabel(plan) }}</option>
                </select>
                <InputError :message="form.errors.plan_id" />
            </div>

            <div>
                <label class="block text-sm font-semibold text-zinc-700 mb-1">Situação da assinatura</label>
                <select v-model="form.subscription_status" :class="inputClass">
                    <option v-for="status in billing.statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                </select>
                <InputError :message="form.errors.subscription_status" />
            </div>

            <div v-if="billing.partners.length">
                <label class="block text-sm font-semibold text-zinc-700 mb-1">Vendido por</label>
                <select v-model="form.partner_id" :class="inputClass">
                    <option :value="null">Venda direta</option>
                    <option v-for="partner in billing.partners" :key="partner.id" :value="partner.id">{{ partner.name }}</option>
                </select>
                <InputError :message="form.errors.partner_id" />
            </div>

            <InputError :message="form.errors.demo" />

            <div class="flex justify-end gap-2">
                <button type="button" @click="$emit('close')" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Cancelar</button>
                <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white disabled:opacity-60">Confirmar</button>
            </div>
        </form>
    </Dialog>
</template>
