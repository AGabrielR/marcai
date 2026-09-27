<script setup>
import { Head } from '@inertiajs/vue3'
import LegalLayout from '@/Layouts/LegalLayout.vue'

defineProps({ legal: { type: Object, default: () => ({}) } })
</script>

<template>
    <Head title="Termos de Uso" />

    <LegalLayout
        :legal="legal"
        title="Termos de Uso"
        subtitle="As regras entre o Marcaí e o negócio que contrata o serviço."
    >
        <section>
            <h2>1. O que é o Marcaí</h2>
            <p>
                O Marcaí é um sistema de agenda e pedidos online. Cada negócio contratante recebe um endereço
                próprio, onde os clientes dele escolhem um serviço e um horário, ou montam um pedido, sem precisar
                instalar aplicativo nem criar conta.
            </p>
            <p>
                O Marcaí <strong>não intermedia pagamento</strong> entre o negócio e o cliente final, não é parte
                do que for combinado entre eles e não presta o serviço anunciado. Somos a ferramenta que organiza
                a agenda.
            </p>
        </section>

        <section>
            <h2>2. Conta e responsabilidade pelo acesso</h2>
            <ul>
                <li>O acesso ao painel é pessoal. Quem tem a senha responde pelo que for feito com ela.</li>
                <li>
                    A senha é guardada como hash e <strong>não pode ser recuperada</strong>, apenas substituída.
                    Guarde-a com cuidado.
                </li>
                <li>Se suspeitar de uso indevido, avise imediatamente pelo contato no fim desta página.</li>
            </ul>
        </section>

        <section>
            <h2>3. Dados dos seus clientes são sua responsabilidade</h2>
            <p>
                Ao usar o Marcaí, o negócio contratante é o <strong>controlador</strong> dos dados dos próprios
                clientes, e o Marcaí é o <strong>operador</strong>. Isso significa que cabe ao contratante:
            </p>
            <ul>
                <li>tratar esses dados de forma lícita e apenas para o atendimento</li>
                <li>
                    atender os pedidos de acesso, correção e exclusão que seus clientes fizerem — a tela Clientes do
                    painel mostra o histórico de cada pessoa, permite corrigir o cadastro e removê-lo
                </li>
                <li>não usar a base para finalidade estranha ao atendimento, como disparo de propaganda</li>
            </ul>
            <p>Os detalhes estão na Política de Privacidade.</p>
        </section>

        <section>
            <h2>4. Planos, pagamento e reajuste</h2>
            <ul>
                <li>O plano contratado, o valor e a forma de pagamento são os combinados na contratação.</li>
                <li>
                    <strong>Reajuste de tabela não altera o valor de quem já assinou.</strong> O preço fica
                    registrado na assinatura no momento da contratação.
                </li>
                <li>
                    Cada plano tem limite de profissionais e de unidades. Ao atingir o limite, o sistema impede
                    novos cadastros até a troca de plano.
                </li>
                <li>Em caso de falta de pagamento, o acesso pode ser suspenso após aviso.</li>
            </ul>
        </section>

        <section>
            <h2>5. O que não é permitido</h2>
            <ul>
                <li>usar o serviço para atividade ilícita ou para oferecer produto cuja venda seja proibida</li>
                <li>tentar acessar dados de outro contratante, ou contornar os limites do plano</li>
                <li>sobrecarregar a infraestrutura de forma automatizada</li>
                <li>revender o acesso como se fosse serviço próprio, sem acordo prévio</li>
            </ul>
            <p>O descumprimento pode levar à suspensão, com aviso sempre que possível.</p>
        </section>

        <section>
            <h2>6. Disponibilidade</h2>
            <p>
                Trabalhamos para manter o serviço no ar, mas <strong>não prometemos disponibilidade
                ininterrupta</strong>. Pode haver parada para manutenção, atualização ou por falha de
                infraestrutura de terceiros. Quando a parada for programada e relevante, avisamos antes.
            </p>
            <p>
                A agenda continua existindo fora do sistema: em caso de indisponibilidade, o negócio segue
                atendendo normalmente quem já estava agendado.
            </p>
        </section>

        <section>
            <h2>7. Encerramento e saída dos dados</h2>
            <ul>
                <li>O contratante pode encerrar quando quiser, sem multa, avisando pelo contato desta página.</li>
                <li>
                    <strong>Antes de encerrar, pode pedir uma cópia dos seus dados</strong> — agendamentos,
                    pedidos, clientes e catálogo — e entregamos em formato aberto.
                </li>
                <li>Encerrado o contrato, os dados são eliminados em até 90 dias.</li>
            </ul>
        </section>

        <section>
            <h2>8. Limites de responsabilidade</h2>
            <p>
                O Marcaí responde por falhas do próprio sistema. <strong>Não respondemos</strong> pelo serviço
                prestado pelo negócio ao cliente final, por cancelamento ou não comparecimento, pelo conteúdo que
                o contratante cadastra, nem por prejuízo decorrente de senha compartilhada por ele.
            </p>
            <p>
                Nada aqui afasta direitos do consumidor previstos no Código de Defesa do Consumidor.
            </p>
        </section>

        <section>
            <h2>9. Mudanças nestes termos</h2>
            <p>
                Alterações relevantes são avisadas no painel antes de passarem a valer. Quem não concordar pode
                encerrar o contrato sem ônus.
            </p>
        </section>

        <section>
            <h2>10. Lei aplicável e foro</h2>
            <p>
                Aplica-se a lei brasileira. Fica eleito o <strong>foro do domicílio do contratante</strong> para
                resolver o que não for resolvido por conversa.
            </p>
        </section>
    </LegalLayout>
</template>
