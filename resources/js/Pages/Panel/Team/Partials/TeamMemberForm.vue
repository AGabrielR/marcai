<script setup>
import { computed } from 'vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import PhoneInput from '@/Components/PhoneInput.vue'
import PasswordInput from '@/Components/PasswordInput.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import { readableOn } from '@/contrast'

const props = defineProps({
    form: { type: Object, required: true },
    professionals: { type: Array, default: () => [] },
    editing: { type: Boolean, default: false },
    memberId: { type: Number, default: null },
})

const linked = computed(() => props.professionals.find((item) => item.id === Number(props.form.professional_id)) || null)

function takenByAnother(professional) {
    return professional.login_id !== null && professional.login_id !== props.memberId
}

const avatarColor = computed(() => linked.value?.color || '#a1a1aa')
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Dados de acesso</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    A pessoa entra pelo endereço da sua agenda usando o e-mail ou o telefone abaixo.
                </p>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome" required />
                        <TextInput v-model="form.name" placeholder="Ex: Rodrigo Silva" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div>
                        <InputLabel value="E-mail" />
                        <TextInput v-model="form.email" type="email" autocomplete="off" placeholder="rodrigo@exemplo.com" />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div>
                        <InputLabel value="Telefone" />
                        <PhoneInput v-model="form.phone" />
                        <InputError :message="form.errors.phone" />
                    </div>

                    <p class="sm:col-span-2 -mt-2 text-xs text-zinc-500">
                        Preencha ao menos um dos dois. Cada e-mail e cada telefone só pode ter um acesso no Marcaí.
                    </p>

                    <div class="sm:col-span-2">
                        <InputLabel :value="editing ? 'Nova senha' : 'Senha'" :required="!editing" />
                        <PasswordInput
                            v-model="form.password"
                            autocomplete="new-password"
                            :placeholder="editing ? 'Deixe em branco para manter a atual' : 'Ao menos 8 caracteres'"
                        />
                        <p class="text-xs text-zinc-500 mt-1.5">
                            {{ editing
                                ? 'Você não vê a senha atual. Preencha só se a pessoa esqueceu e precisa de uma nova.'
                                : 'Passe a senha para a pessoa. Depois ela pode trocar em Minha conta.' }}
                        </p>
                        <InputError :message="form.errors.password" />
                    </div>
                </div>
            </section>

            <section v-if="professionals.length" class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Agenda que a pessoa enxerga</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    Ligado a um profissional, o acesso mostra só os atendimentos dele e usa a vaga que o profissional
                    já ocupa no plano. Sem ligação, mostra a agenda inteira — é o caso de quem cuida da recepção — e
                    ocupa uma vaga própria.
                </p>

                <InputLabel value="Profissional" />
                <select
                    v-model="form.professional_id"
                    class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                >
                    <option :value="null">Nenhum — vê a agenda inteira</option>
                    <option
                        v-for="professional in professionals"
                        :key="professional.id"
                        :value="professional.id"
                        :disabled="takenByAnother(professional)"
                    >
                        {{ professional.name }}{{ professional.active ? '' : ' (inativo)' }}{{ takenByAnother(professional) ? ' — já tem acesso' : '' }}
                    </option>
                </select>
                <InputError :message="form.errors.professional_id" />
            </section>
        </div>

        <div class="space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Situação</h2>
                <StatusToggle v-model="form.active" active-label="Pode entrar" inactive-label="Desativado" />
            </section>

            <section class="surface p-5 sm:p-6">
                <div class="rounded-xl border border-dashed border-zinc-300 bg-zinc-50 p-4">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <div class="flex items-center gap-3">
                        <div
                            class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0"
                            :style="{ backgroundColor: avatarColor, color: readableOn(avatarColor) }"
                        >
                            <span v-if="form.name">{{ form.name.charAt(0).toUpperCase() }}</span>
                            <span v-else>?</span>
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-zinc-800 text-sm break-words">{{ form.name || 'Nome' }}</p>
                            <p class="text-xs text-zinc-500 break-words">
                                {{ linked ? `Vê só a agenda de ${linked.name}` : 'Vê a agenda inteira' }}
                            </p>
                        </div>
                    </div>
                    <p class="text-xs text-zinc-500 mt-3">
                        No painel, a pessoa só abre a agenda do dia e os agendamentos. Serviços, relatórios, cobranças
                        e configurações continuam só com você.
                    </p>
                </div>
            </section>
        </div>
    </div>
</template>
