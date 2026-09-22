<script setup>
import { computed } from 'vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import ColorPicker from '@/Components/ColorPicker.vue'
import StatusToggle from '@/Components/StatusToggle.vue'

const props = defineProps({
    form: { type: Object, required: true },
    locations: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
})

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
                                    ? 'bg-teal-600 text-white border-teal-600'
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
                                    ? 'bg-teal-600 text-white border-teal-600'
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
                                    ? 'bg-teal-600 text-white border-teal-600'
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
                                    ? 'bg-teal-600 text-white border-teal-600'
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

            <section class="surface p-5 sm:p-6 space-y-5">
                <h2 class="text-sm font-bold text-zinc-800">Cor na agenda</h2>
                <ColorPicker v-model="form.color" />
                <InputError :message="form.errors.color" />

                <div class="surface-sunken border-0 p-4">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <div class="flex items-center gap-3">
                        <div
                            class="w-10 h-10 rounded-xl flex items-center justify-center text-white font-bold shrink-0"
                            :style="{ backgroundColor: form.color || '#a1a1aa' }"
                        >
                            <span v-if="form.name">{{ form.name.charAt(0).toUpperCase() }}</span>
                            <span v-else>?</span>
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-zinc-800 text-sm truncate">{{ form.name || 'Nome do profissional' }}</p>
                            <p class="text-xs text-zinc-500 truncate">{{ form.role || 'Sem função definida' }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
