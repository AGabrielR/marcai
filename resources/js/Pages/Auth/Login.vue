<script setup>
import { computed } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import PasswordInput from '@/Components/PasswordInput.vue'
import { readableOn } from '@/contrast'

defineProps({
    isCentral: { type: Boolean, default: true },
})

const page = usePage()
const tenant = computed(() => page.props.tenant)

const brand = computed(() => tenant.value?.primary_color || '#0D9488')
const brandDark = computed(() => tenant.value?.secondary_color || '#18181B')

const form = useForm({
    login: '',
    password: '',
    remember: false,
})

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    })
}
</script>

<template>
    <Head title="Entrar" />

    <div
        class="min-h-screen flex items-center justify-center px-5 py-12"
        :style="{ backgroundColor: brandDark }"
    >
        <div class="w-full max-w-md">
            <div class="text-center mb-8" :style="{ color: readableOn(brandDark) }">
                <img
                    v-if="!tenant"
                    src="/brand/marcai-mark.svg"
                    alt="Marcaí"
                    class="w-16 h-16 rounded-2xl mx-auto mb-4"
                />
                <div
                    v-else-if="!tenant.logo_url"
                    class="w-16 h-16 rounded-2xl flex items-center justify-center text-2xl font-bold mx-auto mb-4"
                    :style="{ backgroundColor: brand, color: readableOn(brand) }"
                >
                    {{ tenant.name.charAt(0).toUpperCase() }}
                </div>
                <img v-else :src="tenant.logo_url" :alt="tenant.name" class="w-16 h-16 rounded-2xl object-cover mx-auto mb-4" />

                <h1 class="text-2xl font-bold">{{ tenant ? tenant.name : 'Marcaí' }}</h1>
                <p class="text-sm opacity-60 mt-1">
                    {{ isCentral ? 'Acesso do administrador' : 'Acesso do painel do cliente' }}
                </p>
            </div>

            <form @submit.prevent="submit" class="bg-white rounded-2xl border border-zinc-200 p-6 space-y-5">
                <div>
                    <InputLabel for="login" value="E-mail ou telefone" required />
                    <TextInput
                        id="login"
                        v-model="form.login"
                        type="text"
                        autocomplete="username"
                        placeholder="voce@email.com ou (67) 99999-9999"
                    />
                    <p v-if="!form.errors.login" class="text-xs text-zinc-500 mt-1.5">
                        No telefone, informe o DDD. Pode digitar com ou sem pontuação.
                    </p>
                    <InputError :message="form.errors.login" />
                </div>

                <div>
                    <InputLabel for="password" value="Senha" required />
                    <PasswordInput id="password" v-model="form.password" autocomplete="current-password" />
                    <InputError :message="form.errors.password" />
                </div>

                <label class="flex items-center gap-2 cursor-pointer">
                    <input v-model="form.remember" type="checkbox" class="w-4 h-4 rounded border-zinc-300" />
                    <span class="text-sm text-zinc-600">Manter conectado</span>
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full px-5 py-2.5 text-sm font-semibold rounded-xl transition-opacity hover:opacity-90 disabled:opacity-60"
                    :style="{ backgroundColor: brand, color: readableOn(brand) }"
                >
                    {{ form.processing ? 'Entrando...' : 'Entrar' }}
                </button>
            </form>

            <p
                v-if="!isCentral"
                class="text-center text-xs opacity-50 mt-6"
                :style="{ color: readableOn(brandDark) }"
            >
                Cliente? Acesse pelo endereço da sua agenda.
            </p>
        </div>
    </div>
</template>
