<script setup>
import { Head } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import PasswordForm from '@/Components/PasswordForm.vue'
</script>

<template>
    <Head title="Minha conta" />

    <PanelLayout title="Minha conta" subtitle="Seus dados de acesso ao painel">
        <PasswordForm action="/painel/minha-conta/senha" />
    </PanelLayout>
</template>
