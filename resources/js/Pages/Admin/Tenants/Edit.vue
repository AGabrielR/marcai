<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import TenantForm from './Partials/TenantForm.vue'

const props = defineProps({
    tenant: { type: Object, required: true },
    owner: { type: Object, default: null },
    centralDomain: String,
    tenantPort: [String, Number],
    modes: { type: Array, default: () => [] },
    billing: { type: Object, default: () => ({ plans: [], partners: [], statuses: [] }) },
    subscription: { type: Object, default: null },
    quota: { type: Object, default: null },
})

const form = useForm({
    name: props.tenant.name,
    slug: props.tenant.slug,
    segment: props.tenant.segment || '',
    mode: props.tenant.mode,
    delivery_enabled: props.tenant.delivery_enabled,
    delivery_fee: props.tenant.delivery_fee ?? '',
    email: props.tenant.email || '',
    phone: props.tenant.phone || '',
    address: props.tenant.address || '',
    active: props.tenant.active,
    is_demo: props.tenant.is_demo,
    referred_by_id: props.tenant.referred_by_id,
    primary_color: props.tenant.primary_color,
    secondary_color: props.tenant.secondary_color,
    timezone: props.tenant.timezone,
    slot_interval_minutes: props.tenant.slot_interval_minutes,
    min_notice_minutes: props.tenant.min_notice_minutes,
    max_advance_days: props.tenant.max_advance_days,
    reminder_minutes_before: props.tenant.reminder_minutes_before,
    owner_name: props.owner?.name || '',
    owner_email: props.owner?.email || '',
    owner_phone: props.owner?.phone || '',
    owner_password: '',
    plan_id: props.subscription?.plan_id ?? null,
    partner_id: props.subscription?.partner_id ?? null,
    subscription_status: props.subscription?.status ?? 1,
    subscription_price: props.subscription?.price ?? null,
    subscription_cycle: props.subscription?.cycle ?? 1,
    started_on: props.subscription?.started_on ?? new Date().toISOString().slice(0, 10),
    subscription_trial_ends_on: props.subscription?.trial_ends_on ?? '',
    subscription_founder: props.subscription?.founder ?? false,
})

function submit() {
    form.put(`/admin/tenants/${props.tenant.id}`)
}
</script>

<template>
    <Head :title="tenant.name" />

    <AdminLayout :title="tenant.name" :subtitle="tenant.url">
        <template #actions>
            <a
                :href="tenant.url"
                target="_blank"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
            >
                Abrir agenda
            </a>
        </template>

        <form @submit.prevent="submit">
            <TenantForm :referral="tenant.referral" :form="form" :central-domain="centralDomain" :tenant-port="tenantPort" :modes="modes" :billing="billing" :quota="quota" :counted-partner-id="subscription?.counted_partner_id ?? null" is-edit />

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar alterações' }}
                </button>
                <Link
                    href="/admin/tenants"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Voltar
                </Link>
            </div>
        </form>
    </AdminLayout>
</template>
