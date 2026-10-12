<script setup>
import { Head } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import PasswordForm from '@/Components/PasswordForm.vue'
import ProfilePhotoForm from '@/Components/ProfilePhotoForm.vue'
</script>

<template>
    <Head title="Minha conta" />

    <PanelLayout title="Minha conta" subtitle="Sua foto e seus dados de acesso ao painel">
        <ProfilePhotoForm action="/painel/minha-conta/foto" />
        <PasswordForm action="/painel/minha-conta/senha" />
    </PanelLayout>
</template>
