<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import TenantForm from './Partials/TenantForm.vue'

defineProps({
    centralDomain: String,
    tenantPort: [String, Number],
    modes: { type: Array, default: () => [] },
    billing: { type: Object, default: () => ({ plans: [], partners: [], statuses: [] }) },
    subscription: { type: Object, default: null },
    quota: { type: Object, default: null },
})

const form = useForm({
    name: '',
    slug: '',
    segment: '',
    mode: 1,
    delivery_enabled: false,
    delivery_fee: '',
    email: '',
    phone: '',
    address: '',
    active: true,
    is_demo: false,
    referred_by_id: null,
    primary_color: '#0D9488',
    secondary_color: '#18181B',
    timezone: 'America/Sao_Paulo',
    slot_interval_minutes: 30,
    min_notice_minutes: 60,
    max_advance_days: 30,
    reminder_minutes_before: 20,
    owner_name: '',
    owner_email: '',
    owner_phone: '',
    owner_password: '',
    plan_id: null,
    partner_id: null,
    subscription_status: 1,
    subscription_price: null,
    subscription_cycle: 1,
    started_on: new Date().toISOString().slice(0, 10),
    subscription_trial_ends_on: '',
    subscription_founder: false,
})

function submit() {
    form.post('/admin/tenants')
}
</script>

<template>
    <Head title="Novo cliente" />

    <AdminLayout title="Novo cliente" subtitle="Cadastre uma nova agenda na plataforma">
        <form @submit.prevent="submit">
            <TenantForm :form="form" :central-domain="centralDomain" :tenant-port="tenantPort" :modes="modes" :billing="billing" />

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Criar cliente' }}
                </button>
                <Link
                    href="/admin/tenants"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Cancelar
                </Link>
            </div>
        </form>
    </AdminLayout>
</template>
