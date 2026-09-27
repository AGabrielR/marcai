<script setup>
import { Head } from '@inertiajs/vue3'
import LegalLayout from '@/Layouts/LegalLayout.vue'

defineProps({ legal: { type: Object, default: () => ({}) } })
</script>

<template>
    <Head title="Política de Privacidade" />

    <LegalLayout
        :legal="legal"
        title="Política de Privacidade"
        subtitle="Como o Marcaí trata dados pessoais, escrito para descrever o que o sistema realmente faz."
    >
        <section>
            <h2>1. Os dois papéis, e por que isso importa</h2>
            <p>
                O Marcaí é usado por negócios — barbearias, salões, confeitarias — que atendem os próprios
                clientes. Isso cria duas relações diferentes, com responsabilidades diferentes:
            </p>
            <ul>
                <li>
                    <strong>Dados de quem contrata o Marcaí</strong> (o dono do negócio e sua equipe): aqui o
                    Marcaí é o <strong>controlador</strong>. Somos nós que decidimos como esses dados são tratados.
                </li>
                <li>
                    <strong>Dados de quem agenda ou faz um pedido</strong> (o cliente final do negócio): aqui quem
                    decide é <strong>o negócio contratante</strong>, que é o controlador. O Marcaí atua como
                    <strong>operador</strong>: guardamos e processamos em nome dele, seguindo as instruções dele.
                </li>
            </ul>
            <p>
                Na prática: se você agendou um horário numa barbearia que usa o Marcaí e quer apagar seus dados,
                o pedido deve ser feito <strong>à barbearia</strong>. Se ela nos acionar, nós executamos.
            </p>
        </section>

        <section>
            <h2>2. Que dados são tratados</h2>
            <p>De quem agenda ou pede:</p>
            <ul>
                <li><strong>Nome e telefone</strong> — necessários para identificar e confirmar o atendimento</li>
                <li><strong>Endereço de entrega</strong> — apenas quando o pedido é entregue, e só nesse caso</li>
                <li><strong>Histórico</strong> do que foi agendado ou pedido, data, valor e situação</li>
                <li>
                    <strong>Cadastro de cliente</strong> em cada negócio, identificado pelo telefone, que reúne esse
                    histórico e as observações que o próprio negócio anotar. O cadastro é separado por negócio:
                    quem agenda em dois lugares tem dois cadastros, e um negócio não vê o do outro
                </li>
                <li><strong>Avaliação</strong>, quando a pessoa escolhe responder — sempre opcional</li>
            </ul>
            <p>De quem usa o painel:</p>
            <ul>
                <li><strong>Nome, telefone e e-mail</strong> (o e-mail é opcional; dá para entrar só com telefone)</li>
                <li><strong>Senha</strong>, guardada como hash — não é possível recuperá-la, só substituí-la</li>
                <li>Dados do negócio: nome, endereço, horário de funcionamento, catálogo</li>
            </ul>
            <p>
                <strong>Não coletamos</strong> CPF, dados bancários, cartão, localização ou qualquer identificador
                de rastreamento publicitário.
            </p>
        </section>

        <section>
            <h2>3. Para que usamos, e com qual base legal</h2>
            <p>
                Os dados servem para <strong>executar o serviço contratado</strong>: montar a agenda, mostrar os
                horários livres, registrar o pedido, avisar o dono do negócio e permitir que ele confirme o
                atendimento. A base legal é a <strong>execução de contrato</strong> (art. 7º, V, da LGPD).
            </p>
            <p>
                Por isso <strong>não pedimos um "aceito" no formulário de agendamento</strong>: quando os dados são
                indispensáveis para prestar o serviço que a pessoa está pedindo, o consentimento não é a base
                adequada — e um checkbox nessa situação daria uma falsa impressão de escolha.
            </p>
            <p>
                <strong>Não usamos os dados para publicidade</strong>, não fazemos perfilamento e não vendemos nem
                alugamos dados para ninguém.
            </p>
        </section>

        <section>
            <h2>4. Com quem os dados são compartilhados</h2>
            <ul>
                <li>
                    <strong>Infraestrutura:</strong> os dados ficam num servidor no Brasil, na Magalu Cloud
                    (região de São Paulo).
                    <template v-if="legal.error_monitoring">
                        Cadastros, agendamentos e pedidos não saem do país; a única exceção é o relatório de erro
                        descrito abaixo, que não leva dado pessoal.
                    </template>
                    <template v-else>Não há transferência internacional.</template>
                </li>
                <li v-if="legal.error_monitoring">
                    <strong>Monitoramento de erros:</strong> quando algo falha no sistema, um relatório técnico — o
                    tipo de erro, a tela em que aconteceu e o trecho de código envolvido — é enviado à Sentry, que o
                    processa fora do Brasil. Antes do envio, o sistema remove nome, telefone, e-mail e tudo o que foi
                    digitado nos formulários; a conta aparece só por um número interno. O relatório serve apenas
                    para corrigir o problema.
                </li>
                <li>
                    <strong>WhatsApp:</strong> o sistema monta um link com a mensagem pronta, e quem envia é o
                    próprio dono do negócio, pelo aparelho dele. <strong>Não há integração com a API do
                    WhatsApp</strong> — nós não enviamos dados para a Meta.
                </li>
                <li>
                    <strong>Notificações:</strong> quem liga o aviso com o app fechado passa a receber pelo serviço
                    do próprio navegador (Google ou Apple). Nesse envio vai o texto do aviso, que inclui o nome de
                    quem agendou e o serviço.
                </li>
            </ul>
            <p>Fora isso, nenhum dado é enviado a terceiros.</p>
        </section>

        <section>
            <h2>5. Por quanto tempo guardamos</h2>
            <p>
                Enquanto o negócio for cliente do Marcaí, o histórico fica disponível para ele — é o registro do
                que foi vendido e atendido.
            </p>
            <p>
                <strong>Quando um registro é excluído no painel, ele sai da vista mas permanece recuperável por
                até 90 dias</strong>, para proteger contra exclusão acidental. Depois desse prazo, a eliminação é
                definitiva. Encerrado o contrato, os dados do negócio e de seus clientes são eliminados em até
                90 dias, ressalvado o que a lei obrigue a manter.
            </p>
            <p>
                <strong>Quando o negócio remove um cliente</strong>, o cadastro sai da vista na hora e, passados os
                mesmos 90 dias, nome, telefone, e-mail, endereço de entrega e observações daquela pessoa são
                apagados em definitivo — inclusive dos agendamentos antigos. O agendamento continua existindo só
                com data, serviço, valor e situação, sem ninguém identificável, para o faturamento do negócio não
                mudar.
            </p>
        </section>

        <section>
            <h2>6. Direitos de quem teve os dados tratados</h2>
            <p>A LGPD garante, no artigo 18, o direito de:</p>
            <ul>
                <li>saber se existe tratamento e acessar os dados</li>
                <li>corrigir dado incompleto, inexato ou desatualizado</li>
                <li>pedir anonimização, bloqueio ou eliminação de dado desnecessário ou excessivo</li>
                <li>pedir a portabilidade dos dados</li>
                <li>revogar consentimento, quando o tratamento se basear nele</li>
            </ul>
            <p>
                Se você <strong>agendou num negócio</strong> que usa o Marcaí, procure esse negócio: é ele quem
                decide sobre esses dados. Se você <strong>é o dono do negócio</strong>, fale conosco pelo contato
                no fim desta página. Respondemos em até 15 dias.
            </p>
        </section>

        <section>
            <h2>7. Cookies</h2>
            <p>O Marcaí usa apenas o necessário para funcionar:</p>
            <ul>
                <li><strong>Cookie de sessão</strong> — mantém quem entrou no painel conectado</li>
                <li><strong>Cookie de segurança (CSRF)</strong> — impede que outro site envie formulários em seu nome</li>
                <li>
                    <strong>Preferências no próprio navegador</strong> — tema claro ou escuro, som do aviso e as
                    últimas notificações. Isso fica só no seu aparelho e nunca chega ao nosso servidor.
                </li>
            </ul>
            <p>
                <strong>Não há cookie de publicidade, rastreamento ou análise de terceiros.</strong> É por isso que
                você não vê aqui aquele aviso de cookies pedindo permissão: não temos o que pedir.
            </p>
        </section>

        <section>
            <h2>8. Segurança</h2>
            <ul>
                <li>Todo o acesso é por <strong>HTTPS</strong>, com certificado próprio para cada endereço</li>
                <li>Senhas são guardadas como <strong>hash</strong>, nunca em texto legível</li>
                <li>
                    Cada negócio tem <strong>sessão e dados isolados</strong>: o painel de um cliente não enxerga o
                    de outro, e o cookie de um endereço não vale no endereço de outro
                </li>
                <li>Cópias de segurança diárias do banco de dados</li>
            </ul>
            <p>
                Nenhum sistema é imune. Em caso de incidente com risco relevante, comunicaremos os afetados e a
                ANPD, como manda o artigo 48 da LGPD.
            </p>
        </section>

        <section>
            <h2>9. Mudanças nesta política</h2>
            <p>
                Se algo mudar de forma relevante, avisamos os clientes pelo painel antes de a alteração valer. A
                data no topo desta página indica a última revisão.
            </p>
        </section>
    </LegalLayout>
</template>
