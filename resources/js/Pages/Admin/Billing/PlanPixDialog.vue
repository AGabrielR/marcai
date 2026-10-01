<script setup>
import { useForm } from '@inertiajs/vue3'
import Dialog from '@/Pages/Admin/Prospects/Partials/Dialog.vue'
import InputError from '@/Components/InputError.vue'
import { formatMoney as money } from '@/format'

const props = defineProps({
    plan: { type: Object, required: true },
})

const emit = defineEmits(['close'])

const form = useForm({
    pix_monthly_code: props.plan.pix?.monthly?.code || '',
    pix_annual_code: props.plan.pix?.annual?.code || '',
    monthly_qr: null,
    annual_qr: null,
    remove_monthly_qr: false,
    remove_annual_qr: false,
})

const cycles = [
    { key: 'monthly', label: 'Mensal', amount: () => props.plan.price },
    { key: 'annual', label: 'Anual', amount: () => props.plan.annual_total },
]

function submit() {
    form.transform((data) => ({
        ...data,
        remove_monthly_qr: data.remove_monthly_qr ? 1 : 0,
        remove_annual_qr: data.remove_annual_qr ? 1 : 0,
    })).post(`/admin/financeiro/planos/${props.plan.id}/pix`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('close'),
    })
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
</script>

<template>
    <Dialog :title="`Pix de cobrança · ${plan.name}`" subtitle="Gere no app do banco um Pix com o valor do plano e cole aqui o QR code e o copia e cola." wide @close="$emit('close')">
        <form @submit.prevent="submit" class="space-y-6">
            <div v-for="cycle in cycles" :key="cycle.key" class="rounded-2xl bg-zinc-50 p-4 space-y-3">
                <p class="text-sm font-semibold text-zinc-800">{{ cycle.label }} · {{ money(cycle.amount()) }}</p>

                <div>
                    <label class="block text-xs font-semibold text-zinc-600 mb-1">Pix copia e cola</label>
                    <textarea v-model="form[`pix_${cycle.key}_code`]" rows="3" placeholder="00020126..." :class="inputClass + ' font-mono text-xs bg-white'" />
                    <InputError :message="form.errors[`pix_${cycle.key}_code`]" />
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <img v-if="plan.pix?.[cycle.key]?.qr_url && !form[`remove_${cycle.key}_qr`]" :src="plan.pix[cycle.key].qr_url" alt="QR code" class="w-24 h-24 rounded-xl bg-white object-contain" />
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-zinc-600 mb-1">Imagem do QR code</label>
                        <input type="file" accept="image/jpeg,image/png,image/webp" @change="form[`${cycle.key}_qr`] = $event.target.files?.[0] || null" class="text-sm text-zinc-600" />
                        <label v-if="plan.pix?.[cycle.key]?.qr_url" class="flex items-center gap-2 mt-2 text-xs text-zinc-600">
                            <input v-model="form[`remove_${cycle.key}_qr`]" type="checkbox" class="rounded border-zinc-300 text-teal-600 focus:ring-teal-500" />
                            Tirar a imagem atual
                        </label>
                        <InputError :message="form.errors[`${cycle.key}_qr`]" />
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" @click="$emit('close')" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Cancelar</button>
                <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white disabled:opacity-60">Salvar</button>
            </div>
        </form>
    </Dialog>
</template>
