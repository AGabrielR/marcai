<script setup>
import ImageCropper from '@/Components/ImageCropper.vue'
import FilePicker from '@/Components/FilePicker.vue'
import { computed, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import Dialog from './Dialog.vue'
import InputError from '@/Components/InputError.vue'
import PhoneInput from '@/Components/PhoneInput.vue'
import ColorPicker from '@/Components/ColorPicker.vue'

const props = defineProps({
    prospect: { type: Object, default: null },
    niches: { type: Array, required: true },
    statuses: { type: Array, required: true },
})

const emit = defineEmits(['close'])

const editing = computed(() => Boolean(props.prospect))
const firstNiche = props.niches[0]

const form = useForm({
    name: props.prospect?.name || '',
    contact_name: props.prospect?.contact_name || '',
    phone: props.prospect?.phone || '',
    instagram: props.prospect?.instagram ? `@${props.prospect.instagram}` : '',
    city: props.prospect?.city || '',
    niche: props.prospect?.niche || firstNiche?.value || 'barbearia',
    color: props.prospect?.color || firstNiche?.color || '#0D9488',
    notes: props.prospect?.notes || '',
    uses_other_system: props.prospect?.uses_other_system || false,
    current_system: props.prospect?.current_system || '',
    whatsapp_invalid: props.prospect?.whatsapp_invalid || false,
    status: props.prospect?.status || 1,
    next_follow_up_on: props.prospect?.next_follow_up_on || '',
    create_demo: true,
    logo: null,
})

const logoForm = useForm({ logo: null, remove_logo: false })
const logoInput = ref(null)

function pickNiche(value) {
    const niche = props.niches.find((item) => item.value === value)

    if (!editing.value && niche) {
        form.color = niche.color
    }
}

function submit() {
    if (editing.value) {
        form.transform((data) => {
            const { create_demo, logo, ...rest } = data

            return { ...rest, next_follow_up_on: rest.next_follow_up_on || null }
        }).put(`/admin/prospeccao/${props.prospect.id}`, {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        })

        return
    }

    form.transform((data) => {
        const { status, next_follow_up_on, whatsapp_invalid, ...rest } = data

        return { ...rest, create_demo: rest.create_demo ? 1 : 0, uses_other_system: rest.uses_other_system ? 1 : 0 }
    }).post('/admin/prospeccao', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('close'),
    })
}

const pendingLogo = ref(null)
const pendingTarget = ref(null)

function cropLogo(file, target) {
    pendingTarget.value = target
    pendingLogo.value = file || null
}

function croppedLogo(file) {
    const target = pendingTarget.value
    pendingLogo.value = null

    if (target === 'form') {
        form.logo = file

        return
    }

    sendLogo(file)
}

function uploadLogo(event) {
    const file = event.target.files?.[0]
    event.target.value = ''
    cropLogo(file, 'demo')
}

function sendLogo(file) {
    logoForm.logo = file
    logoForm.remove_logo = false
    logoForm.post(`/admin/prospeccao/${props.prospect.id}/logo`, {
        forceFormData: true,
        preserveScroll: true,
    })
}

function removeLogo() {
    logoForm.logo = null
    logoForm.remove_logo = true
    logoForm.post(`/admin/prospeccao/${props.prospect.id}/logo`, { preserveScroll: true })
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
</script>

<template>
    <Dialog :title="editing ? 'Editar contato' : 'Adicionar contato'" :subtitle="editing ? prospect.name : 'Quem você quer abordar'" wide @close="$emit('close')">
        <form @submit.prevent="submit" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Nome do negócio</label>
                    <input v-model="form.name" type="text" placeholder="Barbearia do Zé" :class="inputClass" />
                    <InputError :message="form.errors.name" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">WhatsApp</label>
                    <PhoneInput v-model="form.phone" />
                    <InputError :message="form.errors.phone" />
                    <label v-if="editing && form.phone" class="flex items-center gap-2 mt-2 text-xs text-zinc-600">
                        <input v-model="form.whatsapp_invalid" type="checkbox" class="rounded border-zinc-300 text-teal-600 focus:ring-teal-500" />
                        Este número não tem WhatsApp
                    </label>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Instagram</label>
                    <input v-model="form.instagram" type="text" placeholder="@barbeariadoze" :class="inputClass" />
                    <InputError :message="form.errors.instagram" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Nome de quem atende</label>
                    <input v-model="form.contact_name" type="text" placeholder="Zé (opcional)" :class="inputClass" />
                    <InputError :message="form.errors.contact_name" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Cidade</label>
                    <input v-model="form.city" type="text" placeholder="Campo Grande" :class="inputClass" />
                    <InputError :message="form.errors.city" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Segmento</label>
                    <select v-model="form.niche" @change="pickNiche(form.niche)" :class="inputClass">
                        <option v-for="niche in niches" :key="niche.value" :value="niche.value">{{ niche.label }}</option>
                    </select>
                    <p v-if="editing && prospect.demo && form.niche !== prospect.niche" class="text-xs text-amber-700 mt-1">
                        A página de demonstração troca para os serviços de exemplo do novo segmento.
                    </p>
                    <InputError :message="form.errors.niche" />
                </div>
                <div v-if="editing">
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Situação</label>
                    <select v-model="form.status" :class="inputClass">
                        <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                    </select>
                    <InputError :message="form.errors.status" />
                </div>
                <div v-if="editing">
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Retomar em</label>
                    <input v-model="form.next_follow_up_on" type="date" :class="inputClass" />
                    <InputError :message="form.errors.next_follow_up_on" />
                </div>
                <div class="sm:col-span-2 rounded-xl bg-zinc-50 px-4 py-3">
                    <label class="flex items-start gap-3">
                        <input v-model="form.uses_other_system" type="checkbox" class="mt-1 rounded border-zinc-300 text-teal-600 focus:ring-teal-500" />
                        <span class="text-sm text-zinc-700">
                            Já usa outro sistema de agendamento ou pedidos
                            <span class="block text-xs text-zinc-500 mt-0.5">A primeira mensagem passa a comparar: sem criar conta, sem senha, sem aplicativo e com a cara do negócio.</span>
                        </span>
                    </label>
                    <input v-if="form.uses_other_system" v-model="form.current_system" type="text" placeholder="Nome do sistema, se souber" :class="inputClass + ' mt-3 bg-white'" />
                    <InputError :message="form.errors.current_system" />
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Cor da página</label>
                    <ColorPicker v-model="form.color" />
                    <InputError :message="form.errors.color" />
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Anotações</label>
                    <textarea v-model="form.notes" rows="3" placeholder="Respondeu que vai pensar; tem 3 cadeiras; fecha às segundas…" :class="inputClass" />
                    <InputError :message="form.errors.notes" />
                </div>
            </div>

            <div v-if="!editing" class="rounded-xl bg-zinc-50 px-4 py-3 space-y-3">
                <label class="flex items-start gap-3">
                    <input v-model="form.create_demo" type="checkbox" class="mt-1 rounded border-zinc-300 text-teal-600 focus:ring-teal-500" />
                    <span class="text-sm text-zinc-700">Criar a página de demonstração agora</span>
                </label>
                <div v-if="form.create_demo">
                    <label class="block text-xs font-semibold text-zinc-600 mb-1">Logo (opcional — a foto de perfil do Instagram serve)</label>
                    <FilePicker @picked="cropLogo($event, 'form')" />
                    <InputError :message="form.errors.logo || form.errors.demo" />
                </div>
            </div>

            <div v-if="editing && prospect.demo?.is_demo" class="rounded-xl bg-zinc-50 px-4 py-3 flex flex-wrap items-center gap-3">
                <img v-if="prospect.demo.logo_url" :src="prospect.demo.logo_url" alt="" class="w-10 h-10 rounded-xl object-cover" />
                <p class="text-sm text-zinc-600 flex-1 min-w-0">Logo da página de demonstração</p>
                <input ref="logoInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="uploadLogo" />
                <button type="button" @click="logoInput?.click()" :disabled="logoForm.processing" class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 disabled:opacity-60">
                    {{ prospect.demo.logo_url ? 'Trocar logo' : 'Enviar logo' }}
                </button>
                <button v-if="prospect.demo.logo_url" type="button" @click="removeLogo" class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50">Tirar logo</button>
                <InputError class="basis-full" :message="logoForm.errors.logo" />
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" @click="$emit('close')" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Cancelar</button>
                <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white disabled:opacity-60">
                    {{ form.processing ? 'Salvando…' : editing ? 'Salvar' : 'Adicionar' }}
                </button>
            </div>
        </form>
        <ImageCropper :file="pendingLogo" title="Ajuste o logo" @done="croppedLogo" @cancel="pendingLogo = null" />
    </Dialog>
</template>
