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
                <li><strong>Endereço de entrega ou do atendimento</strong> — apenas quando o pedido é entregue ou quando a pessoa escolhe ser atendida em casa, com a região e um ponto de referência opcional, e só nesses casos</li>
                <li><strong>Histórico</strong> do que foi agendado ou pedido, data, valor e situação</li>
                <li>
                    <strong>Cadastro de cliente</strong> em cada negócio, identificado pelo telefone, que reúne esse
                    histórico e as observações que o próprio negócio anotar. O cadastro é separado por negócio:
                    quem agenda em dois lugares tem dois cadastros, e um negócio não vê o do outro
                </li>
                <li>
                    <strong>Família no mesmo telefone</strong>: quando alguém agenda para outra pessoa, como um filho, com o
                    próprio telefone e o nome dela, o negócio passa a ter um cadastro só com o nome dessa pessoa, ligado ao
                    de quem agendou. O contato é sempre o do responsável, e remover o responsável remove a família junto.
                    Nada disso aparece na página de agendamento
                </li>
                <li>
                    <strong>Pagamentos</strong> que o negócio registra: se foi pago, quando e por qual forma (Pix,
                    dinheiro, cartão). O Marcaí não recebe nem processa pagamento; só guarda o que o negócio anotou e,
                    quando o pagamento é pelo Pix online, a situação, o valor e a taxa que o banco ou a instituição de
                    pagamento descontou
                </li>
                <li>
                    <strong>Assinaturas</strong>, quando o negócio inscreve a pessoa num plano mensal: o plano, a mensalidade
                    combinada, as mensalidades com os pagamentos registrados e quais atendimentos o plano cobriu. Quem
                    inscreve e encerra é o negócio; sem pagamento registrado em 5 dias, a assinatura é encerrada sozinha
                </li>
                <li>
                    <strong>Pedido de orçamento</strong>, quando o serviço é feito por orçamento (uma tatuagem, por
                    exemplo): a descrição do que a pessoa quer, as respostas que ela escolheu e as fotos de referência que
                    enviou, o comprovante do Pix quando o negócio pede sinal (imagem ou PDF), o rascunho que o negócio manda
                    para aprovação e o ajuste que a pessoa pede nele. Esses arquivos ficam em área privada: só o negócio e
                    quem tem o link do pedido os veem. O Marcaí não acessa conta bancária
                    nem confirma pagamento: quem confere o sinal é o negócio. Quando a pessoa é removida em definitivo, a
                    descrição, o ajuste pedido, as fotos, o comprovante e o rascunho são apagados
                </li>
                <li><strong>Avaliação</strong>, quando a pessoa escolhe responder — sempre opcional</li>
                <li>
                    <strong>Aparelho lembrado</strong>, quando a pessoa agenda ou pede pelo site, ou abre o link pessoal
                    que o negócio enviou: um código aleatório guardado num cookie do próprio navegador, para oferecer
                    "repetir o da última vez" na próxima visita.
                    Veja como funciona e como desligar na seção 7
                </li>
            </ul>
            <p>De quem pede uma página grátis no site do Marcaí:</p>
            <ul>
                <li>
                    <strong>Nome do negócio, WhatsApp e tipo de negócio</strong> e, se a pessoa informar, o próprio nome, a
                    cidade e o Instagram — usados só para montar a página de demonstração e para a equipe do Marcaí
                    conversar com a pessoa sobre ela
                </li>
            </ul>
            <p>De negócios que a equipe do Marcaí procura para apresentar o sistema:</p>
            <ul>
                <li>
                    <strong>Nome do negócio, cidade e o WhatsApp ou Instagram que o próprio negócio divulga</strong>
                    (por exemplo, no Google Maps ou no perfil público), usados só para oferecer o Marcaí
                </li>
                <li>
                    Se a pessoa pedir para não receber mais mensagens, guardamos apenas uma
                    <strong>impressão digital cifrada</strong> do telefone e do Instagram, sem o número em si, para que
                    ninguém da equipe volte a chamar
                </li>
            </ul>
            <p>De quem usa o painel:</p>
            <ul>
                <li><strong>Nome, telefone e e-mail</strong> (o e-mail é opcional; dá para entrar só com telefone)</li>
                <li><strong>Senha</strong>, guardada como hash — não é possível recuperá-la, só substituí-la</li>
                <li>Dados do negócio: nome, endereço, horário de funcionamento, catálogo</li>
                <li>
                    <strong>Registro de acesso</strong>: data e hora de cada entrada e saída do painel, das tentativas
                    com senha errada, o endereço IP e o tipo de aparelho (por exemplo, "Chrome no Android")
                </li>
                <li>
                    <strong>Histórico de alterações</strong>: quem criou, alterou ou removeu cada registro no sistema,
                    quando e de qual endereço IP, com o valor anterior e o novo de cada campo. Senhas e dados pessoais de
                    quem agenda ou pede não entram no histórico: fica só a indicação de que mudaram
                </li>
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
                Quem pede uma página grátis no site está pedindo um contato da nossa equipe: a base legal é a dos
                <strong>procedimentos preliminares de um contrato, a pedido da pessoa</strong> (art. 7º, V). Basta
                responder pedindo para não ser mais chamado que o contato sai da nossa lista.
            </p>
            <p>
                O contato com negócios que não pediram nada usa o <strong>legítimo interesse</strong> (art. 7º, IX):
                é uma oferta comercial a um negócio, pelo canal que ele mesmo divulga. As mensagens prontas dizem como parar, e
                quem pede para não receber mais entra na lista de bloqueio na hora, inclusive para importações futuras.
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
                    (região de São Paulo). A única transferência internacional é a do Assistente com IA, descrita abaixo, e só quando o dono do negócio o usa.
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
                <li>
                    <strong>Pix pelo site:</strong> se o negócio conectar a conta dele no Mercado Pago, o Pix de um
                    agendamento, pedido ou mensalidade é gerado por essa conta. Vão para o Mercado Pago o valor, uma
                    descrição (serviço, nome do negócio e código) e o e-mail de quem agendou, se foi informado. O dinheiro
                    vai direto para o negócio; o Marcaí não fica com parte nenhuma e não guarda dado de banco ou cartão.
                </li>
                <li>
                    <strong>Assistente com IA:</strong> quando o dono do negócio conversa com o assistente do painel, o que ele
                    escreve e as fotos ou PDFs que envia vão para a Anthropic (Claude), nos Estados Unidos, só para serem
                    organizados em serviços, horários, equipe e outras configurações. Se ele mandar a agenda que já tinha
                    para importar, vão também os nomes, telefones e horários de quem estava nela. A Anthropic trata esses
                    dados em nome do Marcaí, sem usá-los para treinar modelos. Nada é cadastrado sem a confirmação do dono, os
                    arquivos não ficam guardados e a conversa é apagada em definitivo depois de 30 dias, ou antes, quando o
                    dono apaga.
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
                mesmos 90 dias, nome, telefone, e-mail, endereço de entrega ou do atendimento e observações daquela pessoa são
                apagados em definitivo — inclusive dos agendamentos antigos. O agendamento continua existindo só
                com data, serviço, valor e situação, sem ninguém identificável, para o faturamento do negócio não
                mudar.
            </p>
            <p>
                <strong>Os registros de acesso ao painel</strong> (data, hora, endereço IP e tipo de aparelho) ficam
                guardados por <strong>6 meses</strong>, como exige o Marco Civil da Internet (Lei 12.965/2014, art. 15),
                e depois são apagados sozinhos. Só a administração do Marcaí vê esses registros, para segurança e suporte.
            </p>
            <p>
                <strong>O histórico de alterações</strong> fica guardado por <strong>12 meses</strong> e depois é apagado
                sozinho. Serve para segurança e para responder "quem mudou isso?": o dono de cada negócio vê o histórico do
                próprio negócio, sem endereço IP, e a administração do Marcaí vê o de todos.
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
            <p>O Marcaí usa apenas cookies próprios, de quem você está acessando:</p>
            <ul>
                <li><strong>Cookie de sessão</strong> — mantém quem entrou no painel conectado</li>
                <li><strong>Cookie de segurança (CSRF)</strong> — impede que outro site envie formulários em seu nome</li>
                <li>
                    <strong>Cookie que lembra o aparelho</strong> — é o único que não é estritamente necessário, e
                    existe só por conveniência. Depois de agendar ou pedir pelo site de um negócio, o navegador guarda
                    um código aleatório; o nosso servidor guarda só uma versão embaralhada dele (um <em>hash</em>), que
                    não permite refazer o código. Na próxima visita ao <strong>mesmo</strong> negócio, no
                    <strong>mesmo</strong> aparelho, a página mostra o seu primeiro nome e oferece repetir o que foi
                    agendado ou pedido naquele aparelho. Ela nunca mostra telefone, e-mail, endereço nem datas antigas,
                    e o cookie de um negócio não vale em outro. Ele vence em 180 dias.
                </li>
                <li>
                    <strong>Link pessoal</strong> — o negócio pode incluir, na mensagem de WhatsApp que ele mesmo envia,
                    um link que faz o seu aparelho ser lembrado ao abrir. Ele funciona <strong>uma única vez</strong> e
                    vence em 30 dias: se for encaminhado depois de usado, não reconhece mais ninguém. O aparelho
                    lembrado por esse link vai além do que foi feito nele: mostra o nome do seu cadastro naquele
                    negócio e oferece repetir o que você já agendou ou pediu lá, <strong>inclusive</strong> o que foi
                    marcado pelo próprio negócio ou em outro aparelho. Continua sem mostrar telefone, e-mail, endereço
                    ou datas antigas. Por isso, abra o link só no seu próprio aparelho.
                </li>
                <li>
                    <strong>Aviso de página aberta</strong> — enquanto uma página do Marcaí está aberta, o navegador
                    avisa ao nosso servidor, a cada minuto, que ela continua aberta. Serve para sabermos quantas pessoas
                    estão usando o sistema naquele momento. Na página de agendamento ou pedido esse aviso
                    <strong>não identifica ninguém</strong>: vira só uma contagem, que desaparece cerca de dois minutos
                    depois que a página é fechada. Para quem entrou no painel, mostra à administração do Marcaí o nome,
                    a tela aberta e o tipo de aparelho, só enquanto a pessoa está conectada.
                </li>
                <li>
                    <strong>Foto de perfil</strong> — quem tem acesso ao painel pode colocar uma foto, e o negócio pode colocar a
                    dos profissionais. A foto de um profissional aparece na página de agendamento, para o cliente reconhecer
                    com quem vai ser atendido; as demais aparecem só para quem entra no painel. Ela é recortada em quadrado e
                    gravada de novo, sem a localização e os outros dados que o celular grava junto. Quem coloca a foto de
                    outra pessoa precisa da autorização dela. Trocar ou remover apaga a anterior na hora.
                </li>
                <li>
                    <strong>Registro de erros</strong> — quando uma página falha, guardamos o que deu errado, o endereço da
                    página sem os parâmetros, o tipo de aparelho e navegador, o tamanho da tela e se a página estava
                    traduzida pelo navegador. Não guardamos o que foi digitado, e telefone ou e-mail que apareça na mensagem
                    de erro é apagado antes de gravar. O registro some em até 30 dias depois de resolvido ou de parar de acontecer.
                </li>
                <li>
                    <strong>Preferências no próprio navegador</strong> — tema claro ou escuro, som do aviso e as
                    últimas notificações. Isso fica só no seu aparelho e nunca chega ao nosso servidor.
                </li>
            </ul>
            <p>
                <strong>Não há cookie de publicidade, rastreamento ou análise de terceiros.</strong> Nenhum cookie
                acompanha você entre sites nem entre negócios.
            </p>
            <p>
                <strong>Para desligar o aparelho lembrado:</strong> toque em "Não lembrar" na tela de confirmação, ou em
                "Não é você?" na página de agendamento. O código é apagado do nosso servidor e do navegador na hora.
                Isso importa em aparelho compartilhado, como o tablet de uma recepção. Quando o negócio remove o seu
                cadastro, todos os aparelhos lembrados deixam de valer no mesmo instante.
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
