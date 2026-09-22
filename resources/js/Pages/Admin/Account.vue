<script setup>
import { Head } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import PasswordForm from '@/Components/PasswordForm.vue'
</script>

<template>
    <Head title="Minha conta" />

    <AdminLayout title="Minha conta" subtitle="Dados de acesso do administrador">
        <PasswordForm action="/admin/minha-conta/senha" />
    </AdminLayout>
</template>
