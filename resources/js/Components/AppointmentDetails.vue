<script setup>
import { computed, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import StatusBadge from '@/Components/StatusBadge.vue'
import { formatDate, formatMoney } from '@/format'
import { brandStyleFor } from '@/brand'
import RescheduleDialog from '@/Components/RescheduleDialog.vue'
import SwapDialog from '@/Components/SwapDialog.vue'

const props = defineProps({
    appointment: { type: Object, default: null },
})

const emit = defineEmits(['close'])

const page = usePage()
const labels = computed(() => page.props.tenant?.labels || {})
const sellsProducts = computed(() => Boolean(page.props.tenant?.sells_products))

const items = computed(() => props.appointment?.items || [])

const itemsTotal = computed(() =>
    items.value.reduce((sum, item) => sum + Number(item.total || 0), 0)
)

const deliveryFee = computed(() => Number(props.appointment?.delivery_fee || 0))
const rescheduling = ref(false)
const swapping = ref(false)
const canReschedule = computed(() => !sellsProducts.value && props.appointment?.service && [1, 2].includes(props.appointment?.status?.value))

const brandStyle = computed(() => brandStyleFor(page.props.tenant))
const isOwner = computed(() => page.props.auth?.user && !page.props.auth.user.is_staff)
const canToggleClub = computed(() => isOwner.value && (props.appointment?.club || props.appointment?.can_use_club))
const fullyCovered = computed(() => Boolean(props.appointment?.club) && Number(props.appointment?.amount_due ?? 0) <= 0)

const family = ref(null)

watch(() => props.appointment?.id, async (id) => {
    family.value = null

    if (!id || !props.appointment?.customer_id) {
        return
    }

    try {
        const { data } = await axios.get(`/painel/agendamentos/${id}/familia`)

        if (props.appointment?.id === id) {
            family.value = data
        }
    } catch {
        family.value = null
    }
}, { immediate: true })

const showFamily = computed(() => family.value && (family.value.members.length > 1 || family.value.unsure))

function assign(payload) {
    router.patch(`/painel/agendamentos/${props.appointment.id}/cliente`, payload, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    })
}

function confirmDeposit() {
    router.patch(`/painel/agendamentos/${props.appointment.id}/sinal/confirmar`, {}, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    })
}

function refuseDeposit() {
    if (confirm('Marcar que o sinal não chegou? A pessoa vê o aviso e pode mandar outro comprovante.')) {
        router.patch(`/painel/agendamentos/${props.appointment.id}/sinal/recusar`, {}, {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        })
    }
}

function setClub(covered) {
    router.patch(`/painel/agendamentos/${props.appointment.id}/clube`, { covered }, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    })
}
</script>

<template>
    <Teleport to="body">
        <div v-if="appointment" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pb-4 sm:pb-0" :style="brandStyle">
            <div class="absolute inset-0 bg-black/50" @click="$emit('close')" />

            <div class="relative surface w-full max-w-lg max-h-[85vh] overflow-y-auto p-5 sm:p-6">
                <div class="flex items-start gap-3 mb-5">
                    <div class="min-w-0 flex-1">
                        <p class="text-base font-bold text-zinc-900 break-words">{{ appointment.customer_name }}</p>
                        <p class="text-xs text-zinc-600 mt-0.5">
                            Código {{ appointment.code }}
                        </p>
                    </div>
                    <StatusBadge :label="appointment.status.label" :color="appointment.status.color" />
                    <button
                        type="button"
                        title="Fechar"
                        aria-label="Fechar"
                        @click="$emit('close')"
                        class="p-1.5 -mr-1 rounded-lg text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100 transition-colors shrink-0"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                <dl class="space-y-4">
                    <div v-if="appointment.customer_notes" class="surface-sunken border-0 px-4 py-3" data-customer-notes>
                        <dt class="text-[11px] font-semibold text-zinc-500 uppercase tracking-wider">Observações do cadastro</dt>
                        <dd class="text-sm text-zinc-800 whitespace-pre-line break-words mt-1">{{ appointment.customer_notes }}</dd>
                    </div>

                    <div class="surface-quiet px-4 py-3">
                        <dt class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider">Quando</dt>
                        <dd class="text-sm font-semibold text-zinc-800 mt-1">
                            {{ formatDate(appointment.scheduled_date) }} ·
                            {{ appointment.start_time }} às {{ appointment.end_time }}
                        </dd>
                        <div v-if="canReschedule" class="mt-2 flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="rescheduling = true"
                                class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold brand-text hover:bg-zinc-50"
                                data-reschedule
                            >
                                Remarcar
                            </button>
                            <button
                                v-if="!appointment.service.is_class"
                                type="button"
                                @click="swapping = true"
                                class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold brand-text hover:bg-zinc-50"
                                data-swap
                            >
                                Trocar horário
                            </button>
                        </div>
                    </div>

                    <div v-if="showFamily" data-family-picker>
                        <dt id="para-quem" class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider mb-2">Para quem é</dt>
                        <dd>
                            <p v-if="family.unsure" class="text-xs font-semibold text-amber-700 bg-amber-50 rounded-lg px-3 py-2 mb-2" data-unsure-note>
                                Confira para quem é: o nome digitado foi “{{ family.typed }}”.
                            </p>
                            <div role="radiogroup" aria-labelledby="para-quem" class="flex flex-wrap gap-2">
                                <button
                                    v-for="member in family.members"
                                    :key="member.id"
                                    type="button"
                                    role="radio"
                                    :aria-checked="member.id === family.customer_id && !family.unsure"
                                    @click="assign({ customer_id: member.id })"
                                    class="px-3 py-1.5 rounded-xl text-sm font-semibold transition-colors"
                                    :class="member.id === family.customer_id && !family.unsure ? 'brand-solid' : 'bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50'"
                                >
                                    {{ member.name }}
                                </button>
                                <button
                                    v-if="family.unsure"
                                    type="button"
                                    role="radio"
                                    aria-checked="false"
                                    @click="assign({ new: true })"
                                    class="px-3 py-1.5 rounded-xl text-sm font-semibold bg-white border border-dashed border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                                >
                                    Outra pessoa: {{ family.typed }}
                                </button>
                            </div>
                        </dd>
                    </div>

                    <div>
                        <dt class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider mb-1">Contato</dt>
                        <dd class="text-sm text-zinc-700">
                            <p>{{ appointment.customer_phone }}</p>
                            <p v-if="appointment.customer_email" class="text-zinc-500 text-xs mt-0.5">
                                {{ appointment.customer_email }}
                            </p>
                            <a
                                v-if="appointment.whatsapp_url"
                                :href="appointment.whatsapp_url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1.5 mt-2 px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold brand-text hover:bg-zinc-50"
                            >
                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18a8 8 0 0 1-4.1-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8 8 0 1 1 12 20Z" />
                                </svg>
                                Falar no WhatsApp
                            </a>
                        </dd>
                    </div>

                    <div v-if="sellsProducts && items.length">
                        <dt class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider mb-2">Itens</dt>
                        <dd class="space-y-1.5">
                            <p
                                v-for="item in items"
                                :key="item.id"
                                class="flex items-baseline justify-between gap-3 text-sm text-zinc-700"
                            >
                                <span class="min-w-0">
                                    <span class="font-semibold">{{ item.quantity }}x</span> {{ item.name }}
                                </span>
                                <span class="text-zinc-500 shrink-0">{{ formatMoney(item.total) }}</span>
                            </p>
                        </dd>
                    </div>

                    <div v-else-if="appointment.service">
                        <dt class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider mb-1">
                            {{ labels.catalog_singular || 'Serviço' }}
                        </dt>
                        <dd class="text-sm text-zinc-700">{{ appointment.service.name }}</dd>
                    </div>

                    <div v-if="appointment.professional">
                        <dt class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider mb-1">Profissional</dt>
                        <dd class="text-sm text-zinc-700">
                            {{ appointment.professional.name }}
                            <span v-if="appointment.professional.role" class="text-zinc-500">
                                · {{ appointment.professional.role }}
                            </span>
                            <span v-if="appointment.auto_assigned" class="block text-xs text-zinc-500 mt-0.5" data-auto-assigned>Escolhido pela agenda: o cliente não tinha preferência</span>
                        </dd>
                    </div>

                    <div v-if="appointment.at_home" data-home-details>
                        <dt class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider mb-1">Onde</dt>
                        <dd class="text-sm text-zinc-700 space-y-0.5">
                            <p class="font-semibold">Na casa do cliente<span v-if="appointment.service_area"> · {{ appointment.service_area }}</span></p>
                            <p class="break-words">{{ appointment.delivery_address }}</p>
                            <p v-if="appointment.travel_minutes" class="text-zinc-500 text-xs">{{ appointment.travel_minutes }} min de deslocamento reservados antes do horário</p>
                            <p v-if="appointment.delivery_fee > 0" class="text-zinc-500 text-xs">Taxa de deslocamento: {{ formatMoney(appointment.delivery_fee) }} (já no total)</p>
                            <a v-if="appointment.map_url" :href="appointment.map_url" target="_blank" rel="noopener noreferrer" class="inline-flex mt-2 px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50" data-map-link>Abrir no mapa</a>
                        </dd>
                    </div>

                    <div v-else-if="appointment.fulfillment || appointment.location">
                        <dt class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider mb-1">Onde</dt>
                        <dd class="text-sm text-zinc-700">
                            <p v-if="appointment.fulfillment" class="font-semibold">{{ appointment.fulfillment.label }}</p>
                            <p v-if="appointment.delivery_address" class="text-zinc-500 text-xs mt-0.5">
                                {{ appointment.delivery_address }}
                            </p>
                            <p v-if="appointment.location">{{ appointment.location.name }}</p>
                            <p v-if="appointment.location?.address" class="text-zinc-500 text-xs mt-0.5">
                                {{ appointment.location.address }}
                            </p>
                        </dd>
                    </div>

                    <div v-if="appointment.notes">
                        <dt class="text-[11px] font-semibold text-zinc-600 uppercase tracking-wider mb-1">Observações deste agendamento</dt>
                        <dd class="text-sm text-zinc-700 whitespace-pre-line">{{ appointment.notes }}</dd>
                    </div>

                    <div class="surface-sunken border-0 px-4 py-3 space-y-1">
                        <p v-if="items.length" class="flex justify-between gap-3 text-xs text-zinc-500">
                            <span>Itens</span>
                            <span>{{ formatMoney(itemsTotal) }}</span>
                        </p>
                        <p v-if="deliveryFee > 0" class="flex justify-between gap-3 text-xs text-zinc-500">
                            <span>Entrega</span>
                            <span>{{ formatMoney(deliveryFee) }}</span>
                        </p>
                        <p v-if="appointment.promotion" class="flex justify-between gap-3 text-xs font-semibold brand-text" data-promotion-line>
                            <span class="break-words min-w-0">{{ appointment.promotion }}</span>
                            <span class="shrink-0">-{{ formatMoney(appointment.discount) }}</span>
                        </p>
                        <p class="flex justify-between gap-3 text-sm font-bold text-zinc-900">
                            <span>Total</span>
                            <span :class="fullyCovered ? 'line-through text-zinc-500 font-semibold' : ''">{{ formatMoney(appointment.price) }}</span>
                        </p>
                        <p v-if="appointment.deposit_paid > 0" class="flex justify-between gap-3 text-xs font-semibold text-green-600" data-deposit-line>
                            <span>Sinal já pago</span>
                            <span class="shrink-0">-{{ formatMoney(appointment.deposit_paid) }}</span>
                        </p>
                        <template v-if="appointment.club">
                            <p v-if="fullyCovered" class="text-xs mt-1 font-semibold brand-text" data-club-covered>
                                Coberto pelo {{ appointment.club.plan }}: não entra em A receber.
                            </p>
                            <p v-else class="text-xs mt-1 font-semibold brand-text" data-club-covered>
                                {{ appointment.club.plan }}: {{ appointment.club.items_covered }} de {{ appointment.club.items_total }} itens cobertos · cliente paga {{ formatMoney(appointment.amount_due) }}
                            </p>
                        </template>
                        <p v-if="appointment.package_unpaid" class="text-xs mt-0.5 font-semibold text-amber-600" data-package-unpaid>
                            Este atendimento é de um pacote ainda não pago: confirma quando a mensalidade do pacote for paga.
                        </p>
                        <p v-if="appointment.fixed_slot" class="text-xs mt-0.5 text-zinc-500" data-fixed-slot>
                            Horário fixo da assinatura.<template v-if="appointment.fixed_slot.awaiting_payment"> Reservado: confirma sozinho quando a mensalidade for paga.</template>
                        </p>
                        <p v-if="appointment.club?.outside_schedule" class="text-xs mt-0.5 text-amber-600" data-club-outside>
                            Fora do que o plano cobre ({{ appointment.club.schedule }}), {{ appointment.fixed_slot ? 'incluído pelo horário fixo' : 'incluído à mão' }}.
                        </p>
                        <p v-else-if="!fullyCovered || appointment.paid_at" class="text-xs mt-1" :class="appointment.paid_at ? 'text-green-600' : 'text-amber-600'">
                            <template v-if="appointment.paid_at">
                                Pago em {{ appointment.paid_at }}
                                <template v-if="appointment.payment_method">
                                    · {{ appointment.payment_method.label }}
                                </template>
                            </template>
                            <template v-else>Pagamento em aberto</template>
                        </p>
                        <p v-if="appointment.payment_due" class="text-xs mt-0.5 text-amber-600" data-payment-due>
                            Esperando o Pix do cliente até as {{ appointment.payment_due }}. Sem pagamento, o horário é liberado.
                        </p>
                        <p v-if="appointment.online_payment" class="text-xs mt-0.5" :class="appointment.online_payment.after_cancel ? 'text-red-600' : 'text-zinc-500'" data-online-payment-line>
                            Pix pelo {{ appointment.online_payment.gateway }}: {{ appointment.online_payment.status_label.toLowerCase() }} · {{ formatMoney(appointment.online_payment.amount) }}
                            <template v-if="appointment.online_payment.fee !== null"> · taxa {{ formatMoney(appointment.online_payment.fee) }} · você recebe {{ formatMoney(appointment.online_payment.net ?? appointment.online_payment.amount - appointment.online_payment.fee) }}</template>
                            <template v-if="appointment.online_payment.after_cancel"> · chegou depois do cancelamento: devolva pelo app do {{ appointment.online_payment.gateway }}</template>
                        </p>
                        <div v-if="appointment.deposit" class="mt-3 rounded-xl surface-sunken px-3 py-3 space-y-2" data-deposit-panel>
                            <p class="text-xs font-semibold text-zinc-700">
                                Sinal de {{ formatMoney(appointment.deposit.amount) }}:
                                <template v-if="appointment.deposit.state === 'confirmed'">recebido</template>
                                <template v-else-if="appointment.deposit.state === 'sent'">comprovante enviado em {{ appointment.deposit.sent_label }}</template>
                                <template v-else-if="appointment.deposit.state === 'expired'">não chegou no prazo, horário liberado</template>
                                <template v-else-if="appointment.deposit.state === 'refused'">marcado como não recebido, esperando outro comprovante até {{ appointment.deposit.due_label }}</template>
                                <template v-else>esperando o comprovante até {{ appointment.deposit.due_label }}</template>
                            </p>
                            <div v-if="isOwner && ['waiting', 'refused', 'sent'].includes(appointment.deposit.state)" class="flex flex-wrap gap-2">
                                <a
                                    v-if="appointment.deposit.has_proof"
                                    :href="`/painel/agendamentos/${appointment.id}/sinal/comprovante`"
                                    target="_blank"
                                    rel="noopener"
                                    class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 text-xs font-semibold"
                                >
                                    Ver comprovante
                                </a>
                                <button type="button" class="px-3 py-1.5 rounded-lg brand-solid text-xs font-semibold" data-deposit-confirm @click="confirmDeposit">
                                    Confirmar sinal
                                </button>
                                <button
                                    v-if="appointment.deposit.state === 'sent'"
                                    type="button"
                                    class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 text-xs font-semibold"
                                    @click="refuseDeposit"
                                >
                                    Não recebi
                                </button>
                            </div>
                        </div>
                        <button
                            v-if="canToggleClub"
                            type="button"
                            @click="setClub(!appointment.club)"
                            class="mt-2 px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 text-xs font-semibold"
                        >
                            <template v-if="sellsProducts">{{ appointment.club ? 'Cobrar este pedido normalmente' : 'Usar a assinatura do cliente neste pedido' }}</template>
                            <template v-else>{{ appointment.club ? 'Cobrar este atendimento normalmente' : 'Usar a assinatura do cliente neste atendimento' }}</template>
                        </button>
                    </div>
                </dl>
            </div>
        </div>
        <SwapDialog
            v-if="swapping && appointment"
            :appointment="appointment"
            @close="swapping = false; emit('close')"
        />
        <RescheduleDialog
            v-if="rescheduling && appointment"
            :appointment="appointment"
            @saved="emit('close')"
            @close="rescheduling = false"
        />
    </Teleport>
</template>
