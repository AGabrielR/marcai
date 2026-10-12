<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import ProfilePhotoPicker from '@/Components/ProfilePhotoPicker.vue'

const props = defineProps({
    action: { type: String, required: true },
})

const page = usePage()
const user = computed(() => page.props.auth?.user)
</script>

<template>
    <section class="surface p-5 sm:p-6 mb-6 max-w-lg" data-profile-photo>
        <h2 class="text-sm font-bold text-zinc-800 mb-1">Foto de perfil</h2>
        <p class="text-xs text-zinc-500 mb-5">
            {{ user?.photo_is_public
                ? 'Ela aparece para os clientes na hora de escolher com quem agendar, e para a equipe no painel.'
                : 'Ela aparece para a equipe no painel, ao lado do seu nome.' }}
        </p>

        <ProfilePhotoPicker :name="user?.name" :photo="user?.photo_url" :action="props.action" />
    </section>
</template>
