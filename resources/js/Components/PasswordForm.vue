<script setup>
import { computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import PasswordInput from '@/Components/PasswordInput.vue'

const props = defineProps({
    action: { type: String, required: true },
})

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
})

const strength = computed(() => {
    const value = form.password

    if (!value) {
        return null
    }

    let score = 0

    if (value.length >= 8) score++
    if (value.length >= 12) score++
    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++
    if (/\d/.test(value)) score++
    if (/[^A-Za-z0-9]/.test(value)) score++

    if (score <= 2) return { label: 'Fraca', color: 'bg-red-500', width: 'w-1/3' }
    if (score <= 3) return { label: 'Razoável', color: 'bg-amber-500', width: 'w-2/3' }

    return { label: 'Forte', color: 'bg-green-500', width: 'w-full' }
})

function submit() {
    form.put(props.action, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    })
}
</script>

<template>
    <form @submit.prevent="submit" class="max-w-lg">
        <section class="surface p-5 sm:p-6 space-y-5">
            <div>
                <h2 class="text-sm font-bold text-zinc-800">Trocar senha</h2>
                <p class="text-xs text-zinc-500 mt-1">
                    Você precisa da senha atual para definir uma nova. Não enviamos e-mail nenhum nesse processo.
                </p>
            </div>

            <div>
                <InputLabel value="Senha atual" required />
                <PasswordInput v-model="form.current_password" autocomplete="current-password" />
                <InputError :message="form.errors.current_password" />
            </div>

            <div>
                <InputLabel value="Nova senha" required />
                <PasswordInput v-model="form.password" autocomplete="new-password" />

                <div v-if="strength" class="mt-2">
                    <div class="h-1.5 rounded-full bg-zinc-200 overflow-hidden">
                        <div class="h-full rounded-full transition-all" :class="[strength.color, strength.width]" />
                    </div>
                    <p class="text-xs text-zinc-500 mt-1">Força: {{ strength.label }}</p>
                </div>

                <p v-else class="text-xs text-zinc-500 mt-1.5">Ao menos 8 caracteres.</p>
                <InputError :message="form.errors.password" />
            </div>

            <div>
                <InputLabel value="Repita a nova senha" required />
                <PasswordInput v-model="form.password_confirmation" autocomplete="new-password" />
                <InputError :message="form.errors.password_confirmation" />
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="px-5 py-2.5 brand-solid text-white text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
            >
                {{ form.processing ? 'Salvando...' : 'Trocar senha' }}
            </button>
        </section>
    </form>
</template>
