<script setup>
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import StatusToggle from '@/Components/StatusToggle.vue'

defineProps({
    form: { type: Object, required: true },
})
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Dados do local</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    Locais aparecem para quem agenda escolher onde será o atendimento.
                </p>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome do local" required />
                        <TextInput v-model="form.name" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Endereço" />
                        <TextInput v-model="form.address" />
                        <InputError :message="form.errors.address" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Ponto de referência" />
                        <TextInput v-model="form.reference" />
                        <p class="text-xs text-zinc-500 mt-1.5">Ex: sala 32, portão 7, confirmar endereço no WhatsApp.</p>
                        <InputError :message="form.errors.reference" />
                    </div>

                    <div>
                        <InputLabel value="Ordem de exibição" />
                        <NumberInput v-model="form.sort_order" placeholder="0" />
                        <p class="text-xs text-zinc-500 mt-1.5" data-order-hint>Na página de agendamento, o menor número aparece primeiro (0 vem antes de 1). Com o mesmo número, vale a ordem alfabética.</p>
                        <InputError :message="form.errors.sort_order" />
                    </div>
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Situação</h2>
                <StatusToggle v-model="form.active" />
            </section>

            <section class="surface p-5 sm:p-6">
                <div class="surface-sunken border-0 p-4">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-xl brand-soft flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11Z" />
                                <circle cx="12" cy="10" r="2.5" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-zinc-800 text-sm">{{ form.name || 'Nome do local' }}</p>
                            <p class="text-xs text-zinc-500">{{ form.address || 'Sem endereço' }}</p>
                            <p v-if="form.reference" class="text-xs text-zinc-400 mt-0.5">{{ form.reference }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
