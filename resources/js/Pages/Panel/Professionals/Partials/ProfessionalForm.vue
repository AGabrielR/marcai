<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import ColorPicker from '@/Components/ColorPicker.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import { readableOn } from '@/contrast'
import ProfilePhotoPicker from '@/Components/ProfilePhotoPicker.vue'

const props = defineProps({
    form: { type: Object, required: true },
    locations: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
    photoUrl: { type: String, default: null },
    photoAction: { type: String, default: null },
    hasLogin: { type: Boolean, default: false },
})

const page = usePage()
const takesQuotes = computed(() => Boolean(page.props.tenant?.has_quotes))

const everywhere = computed(() => !props.form.location_ids?.length)
const everyService = computed(() => !props.form.service_ids?.length)

function toggle(id) {
    const current = props.form.location_ids || []

    props.form.location_ids = current.includes(id)
        ? current.filter((item) => item !== id)
        : [...current, id]
}

function selectAll() {
    props.form.location_ids = []
}

function toggleService(id) {
    const current = props.form.service_ids || []

    props.form.service_ids = current.includes(id)
        ? current.filter((item) => item !== id)
        : [...current, id]
}

function selectAllServices() {
    props.form.service_ids = []
}
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Dados do profissional</h2>
                <p class="text-xs text-zinc-500 mb-5">Cada profissional tem a própria agenda.</p>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome" required />
                        <TextInput v-model="form.name" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div>
                        <InputLabel value="Função" />
                        <TextInput v-model="form.role" />
                        <p class="text-xs text-zinc-500 mt-1.5">Ex: Barbeiro, Manicure, Personal.</p>
                        <InputError :message="form.errors.role" />
                    </div>

                    <div>
                        <InputLabel value="E-mail" />
                        <TextInput v-model="form.email" type="email" />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div>
                        <InputLabel value="Telefone" />
                        <TextInput v-model="form.phone" />
                        <InputError :message="form.errors.phone" />
                    </div>

                    <div v-if="locations.length" class="sm:col-span-2">
                        <InputLabel value="Unidades onde atende" />
                        <p class="text-xs text-zinc-500 mb-3">
                            Marque quantas quiser. Sem nenhuma marcada, ele atende em todas.
                        </p>

                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="selectAll"
                                class="px-3.5 py-2 rounded-xl text-sm font-semibold border transition-all"
                                :class="everywhere
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                Todas as unidades
                            </button>

                            <button
                                v-for="location in locations"
                                :key="location.id"
                                type="button"
                                @click="toggle(location.id)"
                                class="flex items-center gap-2 px-3.5 py-2 rounded-xl text-sm font-semibold border transition-all"
                                :class="form.location_ids?.includes(location.id)
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                <svg
                                    v-if="form.location_ids?.includes(location.id)"
                                    class="w-3.5 h-3.5"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="3"
                                    viewBox="0 0 24 24"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                                </svg>
                                {{ location.name }}
                            </button>
                        </div>
                        <InputError :message="form.errors.location_ids" />
                    </div>

                    <div v-if="services.length" class="sm:col-span-2">
                        <InputLabel value="Serviços que oferece" />
                        <p class="text-xs text-zinc-500 mb-3">
                            Marque quantos quiser. Sem nenhum marcado, ele oferece todos.
                        </p>

                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="selectAllServices"
                                class="px-3.5 py-2 rounded-xl text-sm font-semibold border transition-all"
                                :class="everyService
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                Todos os serviços
                            </button>

                            <button
                                v-for="service in services"
                                :key="service.id"
                                type="button"
                                @click="toggleService(service.id)"
                                class="flex items-center gap-2 px-3.5 py-2 rounded-xl text-sm font-semibold border transition-all"
                                :class="form.service_ids?.includes(service.id)
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                <svg
                                    v-if="form.service_ids?.includes(service.id)"
                                    class="w-3.5 h-3.5"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="3"
                                    viewBox="0 0 24 24"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                                </svg>
                                {{ service.name }}
                            </button>
                        </div>
                        <InputError :message="form.errors.service_ids" />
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
            <section class="surface p-5 sm:p-6" data-professional-photo>
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Foto</h2>
                <p class="text-xs text-zinc-500 mb-5">Aparece para o cliente na hora de escolher com quem agendar. Muita gente lembra do rosto, não do nome.</p>
                <ProfilePhotoPicker
                    :name="form.name"
                    :color="form.color"
                    :photo="photoUrl"
                    :action="photoAction"
                    :error="form.errors.photo"
                    @picked="(file) => (form.photo = file)"
                >
                    <template v-if="hasLogin">Este profissional tem acesso ao painel e também pode trocar a própria foto em Minha conta.</template>
                </ProfilePhotoPicker>
            </section>

            <section v-if="takesQuotes" class="surface p-5 sm:p-6 space-y-4" data-professional-deposit>
                <div>
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Sinal dos orçamentos</h2>
                    <p class="text-xs text-zinc-500">
                        Desligado, o sinal dos orçamentos com {{ form.name || 'este profissional' }} vai para o estúdio (pelo Pix automático, se a conta do Mercado Pago
                        estiver conectada). Ligado, vai direto para a chave Pix dele, e quem confere o comprovante é você.
                    </p>
                </div>
                <label class="flex items-center gap-3 cursor-pointer">
                    <input v-model="form.deposit_to_self" type="checkbox" class="w-4 h-4 accent-[var(--brand)]" />
                    <span class="text-sm font-semibold text-zinc-800">Receber o sinal na própria chave Pix</span>
                </label>
                <template v-if="form.deposit_to_self">
                    <div>
                        <InputLabel value="Chave Pix" required />
                        <TextInput v-model="form.pix_key" placeholder="E-mail, celular, CPF ou chave aleatória" maxlength="140" />
                        <InputError :message="form.errors.pix_key" />
                    </div>
                    <div>
                        <InputLabel value="Nome do titular" />
                        <TextInput v-model="form.pix_name" placeholder="Como aparece no app do banco" maxlength="120" />
                        <InputError :message="form.errors.pix_name" />
                    </div>
                </template>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Situação</h2>
                <StatusToggle v-model="form.active" />
            </section>

            <section class="surface p-5 sm:p-6 space-y-5">
                <h2 class="text-sm font-bold text-zinc-800">Cor na agenda</h2>
                <ColorPicker v-model="form.color" />
                <InputError :message="form.errors.color" />

                <div class="surface-sunken border-0 p-4">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <div class="flex items-center gap-3">
                        <div
                            class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0"
                            :style="{ backgroundColor: form.color || '#a1a1aa', color: readableOn(form.color || '#a1a1aa') }"
                        >
                            <span v-if="form.name">{{ form.name.charAt(0).toUpperCase() }}</span>
                            <span v-else>?</span>
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-zinc-800 text-sm break-words">{{ form.name || 'Nome do profissional' }}</p>
                            <p class="text-xs text-zinc-500 break-words">{{ form.role || 'Sem função definida' }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
