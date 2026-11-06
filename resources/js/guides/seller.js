export const sellerGuide = {
    title: 'Guia do vendedor',
    intro: 'O que você vê e faz no Marcaí, como a comissão funciona e como apresentar o sistema. Uso interno: não encaminhe, porque tem comissão e processo de venda.',
    groups: [
        {
            id: 'antes-de-comecar',
            title: 'Antes de começar',
            sections: [
                {
                    id: 'quem-e-quem',
                    title: 'Quatro pessoas, um sistema',
                    blocks: [
                        { p: 'Cada negócio que você vende ganha um endereço próprio. Nele o cliente agenda ou encomenda e, no mesmo endereço, o gestor e a equipe entram no painel. Você trabalha num lugar separado: o endereço da plataforma.' },
                        {
                            steps: [
                                { title: 'Vendedor', text: 'Você. Cadastra o negócio, escolhe o plano e acompanha a própria carteira e a comissão. Entra em marcaionline.com.br/login.' },
                                { title: 'Gestor', text: 'O dono do negócio. Monta o catálogo e a equipe, acompanha a agenda, os clientes e o dinheiro. Entra em seunegocio.marcaionline.com.br/login.' },
                                { title: 'Funcionário', text: 'Quem trabalha com o gestor. Vê a agenda que é dele, marca horários e recebe os comunicados. Entra no mesmo /login do negócio.' },
                                { title: 'Cliente', text: 'Quem agenda ou pede. Não cria conta, não baixa aplicativo, não precisa de senha.' },
                            ],
                        },
                        { quote: 'Seu cliente marca pelo link, sem baixar nada. Você e sua equipe acompanham tudo pelo celular ou pelo computador, no mesmo endereço.' },
                    ],
                },
                {
                    id: 'agendamentos-ou-pedidos',
                    title: 'Agendamentos ou pedidos',
                    blocks: [
                        { p: 'É a escolha mais importante do cadastro, porque muda os nomes das telas, o que o cliente escolhe e como o tempo é contado. Na dúvida, pergunte: "Seu cliente marca um horário ou encomenda uma coisa?"' },
                        {
                            compare: {
                                headers: ['Agendamentos', 'Pedidos'],
                                rows: [
                                    ['Para quem', 'Barbearia, salão, manicure, estética, personal, academia, arena, tatuagem', 'Confeitaria, marmitas, doces e salgados, artesanato sob encomenda'],
                                    ['O que o cliente escolhe', 'Um serviço, com duração própria', 'Vários produtos, com quantidade, num carrinho'],
                                    ['Como o tempo conta', 'Horário do atendimento; serviço longo ocupa vários horários seguidos', 'Janela de retirada ou entrega; vários pedidos cabem na mesma janela, até o limite do gestor'],
                                    ['Como recebe', 'No local, na unidade escolhida ou na casa do cliente', 'Retirada ou entrega, com endereço e taxa'],
                                    ['Agenda por pessoa', 'Sim: cada profissional com a própria agenda', 'Não: todo funcionário vê todos os pedidos'],
                                ],
                            },
                        },
                        { p: 'Clientes, "o de sempre", equipe, comunicados, A receber, férias, relatórios, avaliações, assinaturas, promoções e o WhatsApp com mensagem pronta são iguais nos dois.' },
                    ],
                },
            ],
        },
        {
            id: 'carteira',
            title: 'Sua carteira',
            sections: [
                {
                    id: 'minhas-vendas',
                    title: 'Minhas vendas e a sua faixa',
                    blocks: [
                        { p: 'A primeira tela depois do login: quantos negócios da sua carteira estão pagando, a mensalidade somada e a sua comissão por mês, com cada cliente embaixo.' },
                        { image: 'vendedor-vendas', caption: 'Minhas vendas.' },
                        {
                            compare: {
                                headers: ['Clientes ativos', 'Comissão'],
                                rows: [
                                    ['Inicial', '1 a 5', '20%'],
                                    ['Bronze', '6 a 15', '25%'],
                                    ['Prata', '16 a 30', '30%'],
                                    ['Ouro', '31 ou mais', '35%'],
                                ],
                            },
                        },
                        {
                            list: [
                                'A faixa vale para a carteira inteira: o sexto cliente sobe para 25% também os cinco anteriores.',
                                'A comissão é sobre o que o cliente realmente paga, já com o desconto de indicação.',
                                'Cliente de demonstração e assinatura cancelada não contam para a faixa.',
                            ],
                        },
                    ],
                },
                {
                    id: 'mes-gratis-e-repasse',
                    title: 'Mês grátis, mensalidade e o seu repasse',
                    blocks: [
                        { h: 'Para o cliente' },
                        {
                            list: [
                                'O primeiro mês é grátis, em qualquer plano. No cadastro, a situação **Mês grátis** já vem marcada.',
                                'A primeira mensalidade vence no dia 10 seguinte ao fim do mês grátis; depois, todo dia 10. No anual, uma vez por ano, pagando 10 meses e usando 12.',
                                'A cobrança chega no painel do gestor, com o link para pagar no Pix ou no cartão. Paga, a assinatura vira **Ativa**.',
                                'Quem não paga pode ter o acesso bloqueado pelo administrador.',
                            ],
                        },
                        { h: 'Para você' },
                        {
                            list: [
                                'A comissão sai da mensalidade paga, pela faixa da sua carteira. O mês grátis não gera comissão.',
                                'O repasse cai no dia 10 do mês seguinte, por Pix. No anual, a comissão do ano vem de uma vez, no mês em que o cliente paga.',
                                'Cadastre a sua chave Pix em **Minha conta**. Em Minhas vendas, **Seus repasses** mostra quanto vem e quando foi pago.',
                            ],
                        },
                        {
                            gallery: [
                                { image: 'vendedor-pix', caption: 'Minha conta: a chave Pix e o titular.' },
                                { image: 'vendedor-repasses', caption: 'Seus repasses, mês a mês.' },
                            ],
                        },
                        { quote: 'O primeiro mês é por nossa conta. Você decide depois de ver os seus clientes agendando sozinhos.' },
                    ],
                },
                {
                    id: 'avisos-e-materiais',
                    title: 'Avisos e materiais',
                    blocks: [
                        { p: 'Em **Materiais** ficam os guias e as apresentações, sempre na versão mais nova.' },
                        {
                            list: [
                                '**Guia do Marcaí**, para agendamentos e para pedidos: mande o link para o cliente em vez de um PDF. Ele abre no celular e cada parte tem o próprio link, como "Assinaturas" ou "Tatuagem".',
                                'As apresentações (PDF e PowerPoint), para baixar na hora de usar. Os planos e os preços estão no site, em [marcaionline.com.br/#planos](/#planos).',
                                'Este guia é só para você.',
                            ],
                        },
                        { image: 'vendedor-materiais', caption: 'Materiais.' },
                        { p: 'O sino no alto da tela traz as novidades do Marcaí. Os mais importantes abrem sozinhos no seu próximo acesso.' },
                    ],
                },
            ],
        },
        {
            id: 'prospeccao',
            title: 'Prospecção',
            sections: [
                {
                    id: 'pagina-pronta',
                    title: 'A página pronta antes da conversa',
                    blocks: [
                        { p: 'Em vez de explicar o sistema, mostre: cole uma lista de negócios e cada um ganha uma página de demonstração com o próprio nome, mais uma mensagem pronta com o link.' },
                        { image: 'vendedor-prospeccao', caption: 'Prospecção.' },
                        {
                            list: [
                                '**Importar lista**: um negócio por linha, com WhatsApp e/ou Instagram. Ou copie a lista do Google Maps e cole do jeito que vier: o sistema separa nome, telefone e Instagram e pega o segmento e a cidade.',
                                'O sistema cria a página de cada um, com serviços de exemplo do segmento, no ar por 14 dias.',
                                '**Enviar agora**: toque em Abrir no WhatsApp; a mensagem já vai com o nome e o link. Enviou, aparece o próximo.',
                                'Quem não responde volta para a fila em 3 dias e de novo em 5, com a mensagem de retomada.',
                                '**Tornar cliente**: a página de demonstração vira a página dele, já no mês grátis, e a venda fica no seu nome.',
                                '**Meu link de página grátis**: poste no Instagram ou mande no WhatsApp. Quem monta a página por ele entra direto na sua lista.',
                            ],
                        },
                        { image: 'vendedor-demonstracao', phone: true, caption: 'O que o dono do negócio vê ao tocar no link.' },
                        { tip: 'Para o WhatsApp não bloquear o seu número: no máximo 25 primeiras mensagens por dia. Em Mensagens há várias versões de cada texto, e o sistema alterna entre elas.' },
                    ],
                },
                {
                    id: 'acompanhar',
                    title: 'Acompanhar cada contato',
                    blocks: [
                        { p: 'Depois da primeira mensagem, o sistema conta o que o dono fez com a página e põe na sua fila a mensagem certa para o momento.' },
                        { image: 'vendedor-testou', caption: 'Um contato que testou a página.' },
                        {
                            list: [
                                '**Abriu a página**: o cartão mostra quantas vezes e em qual aparelho. As suas próprias aberturas não contam.',
                                '**Testou a página**: agendou ou pediu na demonstração. Vai para o topo de Enviar agora, com uma mensagem que cita o que ele marcou.',
                                '**Abrir agenda**: entra no painel da demonstração, como se fosse o gestor. Bom para mostrar o painel numa conversa.',
                                '**Já usa outro sistema**: marque e diga qual. A primeira mensagem passa a comparar.',
                                '**Este número não tem WhatsApp**: sai da fila do WhatsApp. Com Instagram, segue por lá.',
                                '**Pediu para não receber**: sai da fila, a página sai do ar e o contato fica bloqueado para toda a equipe.',
                            ],
                        },
                    ],
                },
            ],
        },
        {
            id: 'clientes',
            title: 'Seus clientes',
            sections: [
                {
                    id: 'meus-clientes',
                    title: 'Meus clientes',
                    blocks: [
                        { p: 'Só os negócios que você vendeu. É daqui que sai o cadastro de um negócio novo, pelo botão **Novo cliente**.' },
                        { image: 'vendedor-clientes', caption: 'Meus clientes.' },
                        { h: 'Você faz na hora' },
                        { list: ['Cadastrar um negócio novo, com plano e acesso do gestor.', 'Corrigir nome, contato, endereço, cores e regras da agenda.', 'Trocar o e-mail, o telefone ou a senha do gestor.'] },
                        { h: 'Vira pedido de aprovação' },
                        { list: ['Mudar plano, mensalidade, ciclo ou situação da assinatura depois da venda.', 'Inativar ou excluir o cliente.'] },
                        { tip: 'Nada muda até o administrador aprovar. O sistema avisa antes de enviar o pedido.' },
                    ],
                },
                {
                    id: 'cadastrar-negocio',
                    title: 'Cadastrar um negócio',
                    blocks: [
                        { image: 'vendedor-cadastro', caption: 'O cadastro do negócio.' },
                        {
                            steps: [
                                { title: 'Nome e subdomínio', text: 'O subdomínio se preenche sozinho a partir do nome e vira o endereço do negócio. Confira a grafia com o gestor antes de salvar.' },
                                { title: 'O que este cliente vende', text: 'Serviços para agendamentos, Produtos para pedidos. Muda a interface inteira: escolha certo agora.' },
                                { title: 'Contato e endereço', text: 'Aparecem na página do negócio. O segmento vira o subtítulo.' },
                                { title: 'Regras da agenda', text: 'Intervalo, fuso, antecedência e até quantos dias se pode marcar. O gestor ajusta depois em Configurações.' },
                                { title: 'Cores', text: 'O gestor envia o logotipo depois; o sistema garante que o texto continue legível em qualquer cor.' },
                                { title: 'Indicação', text: 'Indicado por dá 10% de desconto a quem indicou, por indicação ativa, até o teto do plano de quem indicou.' },
                                { title: 'Plano e assinatura', text: 'Mês grátis no começo, Mensal ou Anual. O quadro Sua comissão mostra quanto este cliente rende pela faixa da sua carteira.' },
                                { title: 'Acesso do gestor', text: 'Nome, e-mail ou telefone e uma senha provisória. Peça para ele trocar no primeiro acesso.' },
                            ],
                        },
                        { image: 'vendedor-mes-gratis', caption: 'Plano e mês grátis.' },
                        { tip: '"Pessoas" no plano não são logins: conta cada profissional e cada login de recepção. O login de um profissional usa a vaga dele.' },
                    ],
                },
                {
                    id: 'entrega-ao-gestor',
                    title: 'Depois de salvar: a entrega ao gestor',
                    blocks: [
                        {
                            steps: [
                                { title: 'Os dois endereços', text: 'A página pública, para divulgar, e o /login, para ele entrar.' },
                                { title: 'Primeiros passos', text: 'Horários, serviços ou produtos com preço e, se for o caso, profissionais e unidades. O painel mostra o que falta, e a **Marcaí IA** faz isso numa conversa: o gestor manda a foto da tabela de preços e só confere. Se a página veio da sua demonstração, ela começa trocando os exemplos pelos dele.' },
                                { title: 'No celular', text: 'Instalar o painel na tela de início e ligar os avisos pelo sino.' },
                                { title: 'O guia', text: 'Mande o link do Guia do Marcaí do tipo de negócio dele. Tem a resposta para quase tudo do dia a dia.' },
                            ],
                        },
                    ],
                },
            ],
        },
        {
            id: 'na-conversa',
            title: 'Na conversa',
            sections: [
                {
                    id: 'frases',
                    title: 'Frases que funcionam',
                    blocks: [
                        { quote: 'Cada barbeiro entra com a senha dele e vê só a agenda dele. O faturamento e a lista de clientes ficam só com você.' },
                        { quote: 'A cliente de toda semana abre o link e o horário de sempre já vem escolhido. Em três toques ela está marcada.' },
                        { quote: 'Com a assinatura, a cliente de toda semana paga uma vez por mês, e você sabe quanto vai entrar antes de o mês começar.' },
                        { quote: 'Quem não liga para quem atende escolhe Sem preferência e vê os horários de toda a equipe. Mais horário na tela é mais agendamento fechado.' },
                        { quote: 'Você não precisa cadastrar nada na mão: manda a foto da sua tabela de preços para a Marcaí IA, ela monta tudo e você só confere. Dá até para trazer a agenda do caderno por foto.' },
                        { p: 'Para mostrar uma função com calma, mande o link da parte certa do Guia do Marcaí: cada título tem o botão **Copiar link**.' },
                    ],
                },
                {
                    id: 'quem-ve-o-que',
                    title: 'Quem vê o quê',
                    blocks: [
                        {
                            compare: {
                                headers: ['Gestor', 'Funcionário'],
                                rows: [
                                    ['Agenda do dia e Agendamentos', 'Tudo', 'Ligado a profissional: só a dele. Recepção: tudo'],
                                    ['Aviso de agendamento novo', 'Todos', 'Os dele, ou todos na recepção'],
                                    ['Clientes, catálogo, equipe e configurações', 'Sim', 'Não'],
                                    ['A receber, relatórios e avaliações', 'Sim', 'Não'],
                                    ['Comunicados', 'Envia e recebe', 'Recebe'],
                                ],
                            },
                        },
                        { p: 'E você? Vê só a própria carteira: Minhas vendas, Prospecção (só a sua lista), Meus clientes, Materiais, os avisos e Minha conta. Não vê a agenda nem os clientes dos negócios que vendeu.' },
                    ],
                },
            ],
        },
    ],
}
