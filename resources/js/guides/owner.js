export const ownerGuide = {
    title: 'Guia do Marcaí',
    intro: {
        s: 'Como funciona o Marcaí para quem atende com hora marcada: a página em que o seu cliente marca sozinho e o painel em que você acompanha tudo.',
        p: 'Como funciona o Marcaí para quem vende sob encomenda: a página em que o seu cliente faz o pedido sozinho e o painel em que você acompanha tudo.',
    },
    groups: [
        {
            id: 'comecar',
            title: 'Começar',
            sections: [
                {
                    id: 'o-que-e',
                    title: 'O que é o Marcaí',
                    blocks: [
                        { p: { s: 'Um endereço na internet que **agenda por você**. O seu negócio ganha um link próprio, com o seu nome, as suas cores e o seu logotipo. Você coloca o link no Instagram, no WhatsApp e no cartão, e os horários chegam organizados.', p: 'Um endereço na internet que **anota os pedidos por você**. O seu negócio ganha um link próprio, com o seu nome, as suas cores e o seu logotipo. Você coloca o link no Instagram, no WhatsApp e no cartão, e as encomendas chegam organizadas.' } },
                        {
                            steps: [
                                { title: { s: 'O cliente marca sozinho, a qualquer hora', p: 'O cliente pede sozinho, a qualquer hora' }, text: { s: 'Pelo celular, sem baixar aplicativo, sem criar conta e sem senha. Ele só vê os horários que estão livres de verdade.', p: 'Pelo celular, sem baixar aplicativo, sem criar conta e sem senha. Ele vê as fotos, monta o carrinho e escolhe quando retirar ou receber.' } },
                                { title: 'Você fica sabendo na hora', text: { s: 'O agendamento novo aparece no painel com som e chega como notificação no seu celular, mesmo com o navegador fechado.', p: 'O pedido novo aparece no painel com som e chega como notificação no seu celular, mesmo com o navegador fechado.' } },
                                { title: 'Tudo num lugar só', text: { s: 'Agenda, clientes, o que falta receber, faturamento e equipe. No celular, no balcão ou no computador.', p: 'Pedidos, clientes, o que falta receber, faturamento e equipe. No celular, no balcão ou no computador.' } },
                            ],
                        },
                        { image: { s: 'servico-catalogo', p: 'produto-catalogo' }, phone: true, caption: { s: 'A página do seu negócio, com os seus serviços.', p: 'A página do seu negócio, com os seus produtos.' } },
                    ],
                },
                {
                    id: 'como-comeca',
                    title: 'Como começa',
                    blocks: [
                        {
                            steps: [
                                { title: 'Seu endereço e seu acesso', text: 'Criamos o seu endereço e o seu acesso ao painel, já com as suas cores. O primeiro mês é grátis.' },
                                { title: 'Horários e catálogo', text: { s: 'Você cadastra os horários de funcionamento e os serviços, com preço e duração, ou pede para a [Marcaí IA](#marcai-ia) montar tudo a partir de uma foto da sua tabela.', p: 'Você cadastra os horários de funcionamento e os produtos, com foto e preço, ou pede para a [Marcaí IA](#marcai-ia) montar tudo a partir de uma foto do seu cardápio.' } },
                                { title: 'Divulgue o link', text: { s: 'A partir daí, o cliente marca e você acompanha.', p: 'A partir daí, o cliente pede e você acompanha.' } },
                            ],
                        },
                        { tip: 'Para entrar no painel, abra o endereço do seu negócio e toque em **Entrar**, no alto da página.' },
                    ],
                },
                {
                    id: 'marcai-ia',
                    title: 'Marcaí IA: configure conversando',
                    blocks: [
                        { p: { s: 'A **Marcaí IA** é o nosso agente de configuração, no menu do painel. Você escreve do seu jeito ou manda uma foto da sua tabela de preços, e ela monta os seus serviços, horários, equipe e cores. Ela também traz a agenda que você já tem, de uma foto do caderno ou de um PDF de outro sistema.', p: 'A **Marcaí IA** é o nosso agente de configuração, no menu do painel. Você escreve do seu jeito ou manda uma foto do seu cardápio, e ela monta os seus produtos com preço, os horários de retirada ou entrega e as cores da página.' } },
                        {
                            steps: [
                                { title: 'Conte ou mande a foto', text: { s: 'Ex.: "corte R$ 40, 30 minutos; barba R$ 30; atendo de segunda a sábado das 9h às 19h".', p: 'Ex.: "bolo de pote R$ 12, brigadeiro R$ 3,50; entrego de terça a sábado".' } },
                                { title: 'Confira o cartão', text: 'Ela devolve um resumo do que entendeu. Toque em **Editar** para mudar um preço, um nome ou tirar algum item.' },
                                { title: 'Confirme', text: 'Só ao tocar em **Confirmar** a mudança vai para a sua página. **Descartar** não muda nada.' },
                            ],
                        },
                        { p: 'Em **Sua configuração**, no alto da conversa, ficam todos os passos, com **Fazer agora** em cada um. Se a sua página veio de uma demonstração, ela começa trocando os itens e o horário de exemplo pelos seus.' },
                        { tip: 'Nada é salvo sem você confirmar. São até **15 mensagens por dia** (foto ou PDF conta como uma), e a conversa é apagada sozinha depois de 30 dias. Se preferir, tudo continua dando para fazer pelo menu, um por um.' },
                        {
                            faq: [
                                { q: 'Ela marca ou cancela atendimentos sozinha?', a: 'Não. Ela só propõe; quem grava é você, ao confirmar. Na importação da agenda, horário ocupado ou fora do expediente fica de fora e ela avisa.' },
                                { q: 'O que vai para a IA?', a: 'Só o que você escreve ou envia na conversa. Se mandar a agenda para importar, vão os nomes e telefones que estiverem nela. Os arquivos não ficam guardados.' },
                                { q: 'Dá para desligar?', a: 'Dá: em Configurações → Módulos, desligue a Marcaí IA e o item some do menu.' },
                            ],
                        },
                    ],
                },
                {
                    id: 'primeiros-passos',
                    title: 'Primeiros passos, Divulgar e Sua semana',
                    blocks: [
                        { p: 'Ao entrar no painel, você vê o que falta para a sua página ficar pronta. Cada passo leva direto à tela certa, e o cartão some quando tudo está feito.' },
                        { image: { s: 'painel-primeiros-passos', p: 'pedidos-primeiros-passos' }, caption: { s: 'Primeiros passos: serviços, horários, logotipo, WhatsApp e avisos no celular.', p: 'Primeiros passos: produtos, horários, logotipo, WhatsApp e avisos no celular.' } },
                        { h: 'Divulgar' },
                        { p: { s: 'Em **Divulgar** estão o seu link, o texto pronto para a bio do Instagram e um cartaz A4 com o seu logotipo, a sua cor e o QR code. O cliente aponta a câmera e já agenda.', p: 'Em **Divulgar** estão o seu link, o texto pronto para a bio do Instagram e um cartaz A4 com o seu logotipo, a sua cor e o QR code. O cliente aponta a câmera e já faz o pedido.' } },
                        { image: { s: 'servico-cartaz', p: 'pedidos-cartaz' }, phone: true, caption: 'O cartaz, pronto para imprimir.' },
                        { h: 'Sua semana' },
                        { p: { s: 'Na Agenda do dia, depois dos horários: quantos agendamentos chegaram, quantos vieram pelo link sem você digitar e quanto entrou, comparando com a semana anterior.', p: 'Nos Pedidos do dia, depois da lista: quantos pedidos chegaram, quantos vieram pelo link sem você digitar e quanto entrou, comparando com a semana anterior.' } },
                        { image: { s: 'painel-sua-semana', p: 'pedidos-sua-semana' }, caption: 'Sua semana.' },
                    ],
                },
                {
                    id: 'catalogo',
                    title: { s: 'Seus serviços', p: 'Seus produtos' },
                    blocks: [
                        { p: { s: 'Cada serviço tem nome, preço, duração e foto, se quiser. Ativou, aparece na página; desativou, some na hora. Serviço sem preço aparece como "Sob consulta".', p: 'Cada produto tem nome, preço, descrição e foto. Ativou, aparece na página; desativou, some na hora. A foto amplia com um toque, então vale caprichar.' } },
                        {
                            list: {
                                s: [
                                    'A duração conta em blocos da sua agenda: um serviço de uma hora ocupa os horários seguidos e nunca atravessa o seu almoço.',
                                    '**Turma**: informe as vagas e várias pessoas marcam no mesmo horário, até lotar. Serve para aula em grupo, funcional, crossfit.',
                                    '**Por orçamento**: o serviço pede a ideia e as fotos antes de marcar. Veja [Tatuagem e trabalho sob medida](#orcamento).',
                                    'A ordem de exibição define quem aparece primeiro: o menor número vem antes.',
                                ],
                                p: [
                                    'Você decide quantos pedidos cabem em cada janela de retirada ou entrega; quando enche, ela some da página.',
                                    'Produto que é feito sob medida, como bolo personalizado, pode pedir orçamento antes.',
                                    'A ordem de exibição define quem aparece primeiro: o menor número vem antes.',
                                ],
                            },
                        },
                    ],
                },
            ],
        },
        {
            id: 'pagina',
            title: 'A página do seu cliente',
            sections: [
                {
                    id: 'como-o-cliente-marca',
                    title: { s: 'Como o cliente marca um horário', p: 'Como o cliente faz um pedido' },
                    blocks: [
                        { p: { s: 'Um passo por tela, com botões grandes, pensado para o celular. Passo com uma opção só é pulado sozinho. Leva menos de um minuto.', p: 'Como numa loja on-line: catálogo com foto, carrinho com quantidades, retirada ou entrega e a janela de horário. O total aparece antes de confirmar.' } },
                        {
                            gallery: {
                                s: [
                                    { image: 'servico-catalogo', caption: 'O serviço, com preço e duração.' },
                                    { image: 'servico-calendario', caption: 'O dia, num calendário.' },
                                    { image: 'servico-horarios', caption: 'O horário, só os livres.' },
                                    { image: 'servico-dados', caption: 'Nome e telefone, e pronto.' },
                                ],
                                p: [
                                    { image: 'produto-carrinho', caption: 'O carrinho, com as quantidades.' },
                                    { image: 'produto-entrega', caption: 'Retirada ou entrega, com a taxa.' },
                                    { image: 'produto-janelas', caption: 'A janela para retirar ou receber.' },
                                    { image: 'produto-resumo', caption: 'O resumo, com o total.' },
                                ],
                            },
                        },
                        {
                            list: {
                                s: [
                                    'Tem mais de uma unidade ou mais de um profissional? O cliente escolhe onde e com quem, ou marca **Sem preferência**.',
                                    'Dois clientes no mesmo horário ao mesmo tempo? Só um consegue; o outro vê a grade atualizada.',
                                    'Você escolhe com quanta antecedência e até quando dá para marcar. Veja [Até quando a agenda abre](#abertura-da-agenda).',
                                    'A página tem as suas cores e o seu nome, não os do Marcaí, e pode ser instalada na tela de início, como um aplicativo.',
                                ],
                                p: [
                                    'Você decide se entrega, qual é a taxa e quantos pedidos cabem em cada janela.',
                                    'O endereço de entrega chega junto com o pedido e não fica guardado para o próximo: o cliente digita a cada vez.',
                                    'Você escolhe com quanta antecedência e até quando dá para pedir. Veja [Até quando a agenda abre](#abertura-da-agenda).',
                                    'A página tem as suas cores e o seu nome, não os do Marcaí, e pode ser instalada na tela de início, como um aplicativo.',
                                ],
                            },
                        },
                    ],
                },
                {
                    id: 'profissionais',
                    title: 'Profissionais e Sem preferência',
                    modes: ['s'],
                    blocks: [
                        { p: 'Cada profissional tem a própria agenda: 14h com o Marcos não ocupa 14h com o Rodrigo. Cada um pode ter o próprio catálogo (lista vazia quer dizer que faz tudo), atender em uma ou em várias unidades e ter foto, porque muita gente lembra do rosto e não do nome.' },
                        { image: 'painel-profissionais', caption: 'Profissionais, com a agenda e os serviços de cada um.' },
                        { h: 'Sem preferência' },
                        { p: 'Quem não liga para quem vai atender escolhe **Sem preferência** e vê os horários livres da equipe toda. O sistema escolhe quem está livre na hora de confirmar, e o nome aparece na confirmação.' },
                        { image: 'servico-profissional', phone: true, caption: 'Sem preferência, antes da lista dos profissionais.' },
                        {
                            list: [
                                'Em **Configurações → Agendamento** você liga ou desliga a opção e escolhe quem recebe: quem tem menos atendimentos no dia, a ordem de exibição dos profissionais ou revezamento.',
                                'No painel, "Qualquer profissional" segue a mesma regra. Num pacote de várias semanas, o sistema mantém a mesma pessoa e só troca nas datas em que ela estiver ocupada.',
                                'O detalhe do atendimento mostra "Escolhido pela agenda" quando o cliente não escolheu.',
                            ],
                        },
                    ],
                },
                {
                    id: 'quem-volta',
                    title: 'Quem volta, repete com um toque',
                    blocks: [
                        { p: { s: 'No mesmo celular, o cliente é recebido pelo nome e encontra o último serviço pronto para repetir. É o jeito mais rápido de o cliente fiel voltar.', p: 'No mesmo celular, o cliente é recebido pelo nome e encontra o último pedido pronto para repetir. É o jeito mais rápido de o cliente fiel voltar.' } },
                        { image: { s: 'vitrine/servico-de-sempre', p: 'vitrine/produto-de-sempre' }, phone: true, caption: '"Oi, Juliana! Quer agilizar?"' },
                        {
                            list: [
                                { s: '**Repetir o da última vez**: serviço, profissional e unidade já vêm escolhidos. O cliente só escolhe o dia e o horário.', p: '**Repetir o da última vez**: o carrinho volta com as mesmas quantidades. O cliente só confere e escolhe quando.' },
                                '**O de sempre**: quando o cliente repete uma combinação, ela vira um atalho próprio.',
                                '**Quem marca pelo WhatsApp também**: a mensagem de confirmação que você manda leva um link pessoal. O cliente toca, e o celular dele passa a ser reconhecido na sua página.',
                                'O preço é sempre o de hoje; o que saiu do catálogo cai fora com um aviso.',
                            ],
                        },
                        { tip: 'O celular só lembra do que foi feito nele. Ninguém vê o histórico de outra pessoa digitando o telefone dela, e o cliente pode pedir para o aparelho esquecer a qualquer momento.' },
                    ],
                },
                {
                    id: 'confirmacao-e-avaliacao',
                    title: 'Depois de confirmar',
                    blocks: [
                        { p: 'O cliente recebe um código e o resumo. A avaliação é opcional: uma nota de 0 a 10 e três perguntas, em menos de um minuto. Você acompanha as notas em **Avaliações**.' },
                        { image: { s: 'servico-confirmacao', p: 'produto-confirmacao' }, phone: true, caption: 'A confirmação, com o código.' },
                        {
                            list: [
                                'O cliente não cancela nem remarca sozinho: isso é com você, pelo WhatsApp.',
                                'O sistema não manda mensagem sozinho. A confirmação, o lembrete e a cobrança saem do seu WhatsApp, já prontos, com um toque seu e sem custo por mensagem.',
                            ],
                        },
                    ],
                },
            ],
        },
        {
            id: 'dia-a-dia',
            title: 'O dia a dia',
            sections: [
                {
                    id: 'agenda-do-dia',
                    title: { s: 'A agenda do dia', p: 'Os pedidos do dia' },
                    blocks: [
                        { p: { s: 'Quem vem, a que horas, qual serviço e com quem. Um toque para confirmar, concluir ou avisar o cliente.', p: 'O que sai em cada janela, o que é retirada e o que é entrega, com o endereço. Um toque para confirmar, concluir ou avisar o cliente.' } },
                        { image: { s: 'vitrine/painel-agenda', p: 'pedidos-agenda' }, caption: { s: 'A agenda do dia, por profissional e por unidade.', p: 'Os pedidos do dia, janela por janela.' } },
                        {
                            list: {
                                s: [
                                    'Em cada atendimento ficam à vista o WhatsApp e o próximo passo (**Confirmar** ou **Concluir**); o botão **Mais** guarda o resto, como o mapa e **Cancelar**, que sempre pede confirmação.',
                                    'Horário livre tem o botão **Agendar**: abre o novo agendamento já com o dia, a hora, o profissional e a unidade. No celular, horários livres seguidos viram uma linha só ("6 livres até 11:30"); toque nela para ver um por um.',
                                    'Aviso na hora: agendamento novo aparece com som no painel e como notificação no celular.',
                                    'Lembrete antes do atendimento, com o nome do cliente e o serviço.',
                                    'WhatsApp com a mensagem pronta para confirmar, lembrar ou cobrar.',
                                ],
                                p: [
                                    'Aviso na hora: pedido novo aparece com som no painel e como notificação no celular.',
                                    'Lembrete antes da janela, com o nome do cliente e o que foi pedido.',
                                    'WhatsApp com a mensagem pronta para confirmar, lembrar ou cobrar.',
                                ],
                            },
                        },
                        { image: { s: 'vitrine/painel-mobile', p: 'pedidos-mobile' }, phone: true, caption: 'O mesmo painel no celular.' },
                    ],
                },
                {
                    id: 'pelo-painel',
                    title: { s: 'Quem marca pelo WhatsApp', p: 'Pedidos que chegam pelo WhatsApp' },
                    blocks: [
                        { p: { s: 'Quem liga ou manda mensagem também entra na agenda, pelo painel, em **Agendamentos → Novo**. Assim a agenda fica completa, e os relatórios e a cobrança também.', p: 'A encomenda que chega por mensagem ou no balcão entra pelo painel, em **Pedidos → Novo**, com os itens, retirada ou entrega e a janela. Fica junto com as que vieram pelo link.' } },
                        { image: { s: 'vitrine/painel-novo-agendamento-escuro', p: 'pedidos-novo-pedido' }, caption: { s: 'O novo agendamento pelo painel.', p: 'O novo pedido pelo painel.' } },
                        { h: { s: 'Cliente fixo? Marque o pacote de uma vez', p: 'Todas as encomendas numa lista só' } },
                        { p: { s: 'Toda semana, a cada 15 dias, todo mês ou todo dia. Oito semanas saem num clique; se uma data já estiver ocupada, ela é pulada e o resto é marcado.', p: 'Em **Pedidos**: a lista abre nos próximos e tem a aba **Anteriores** para o que já passou; a busca por nome, telefone ou código, o filtro por situação e o de período (**De** e **Até**) olham tudo. No celular, situação e período ficam atrás do botão **Filtros**. Em cada linha, **Alterar situação** muda a situação do pedido, e o selo ao lado do nome mostra a atual.' } },
                    ],
                },
                {
                    id: 'trocar-horario',
                    title: 'Remarcar e trocar horário',
                    modes: ['s'],
                    blocks: [
                        { p: 'No detalhe do atendimento, **Remarcar** muda o dia ou a hora, conferindo se o horário novo está livre.' },
                        { p: 'A cliente das 15h vai atrasar e a das 15h30 pode vir antes? **Trocar horário**: escolha a outra pessoa e confirme. As duas trocam de lugar, no mesmo dia ou em dias diferentes, e o sistema só deixa se as duas couberem.' },
                        {
                            list: [
                                '**Já combinei com as duas pessoas**: marcada, as duas continuam como estão; desmarcada, voltam para Pendente até confirmarem.',
                                'No fim, um botão de WhatsApp para cada pessoa, com a mensagem de remarcação pronta.',
                            ],
                        },
                    ],
                },
                {
                    id: 'ferias-e-bloqueios',
                    title: 'Férias, feriados e folgas',
                    blocks: [
                        { p: 'Em **Férias e bloqueios**, feche um dia, um período ou só uma faixa de horas, para o negócio todo, uma unidade ou um profissional. A página para de oferecer esses horários.' },
                        { p: { s: 'Antes de salvar, o sistema mostra quem já estava marcado, para você remarcar ou avisar. Nada é cancelado sozinho.', p: 'Antes de salvar, o sistema mostra os pedidos que já estavam marcados, para você ajustar ou avisar. Nada é cancelado sozinho.' } },
                        { image: 'painel-bloqueios', caption: 'Férias e bloqueios.' },
                    ],
                },
                {
                    id: 'sinal',
                    title: 'Sinal por Pix para reservar',
                    blocks: [
                        { p: { s: 'Para quem só marca com sinal: em **Configurações → Agendamento → Sinal por Pix para reservar**, ligue o sinal, escolha uma porcentagem do valor ou um valor fixo, o prazo para mandar o comprovante e a sua chave Pix.', p: 'Para quem só aceita encomenda com sinal: em **Configurações → Agendamento → Sinal por Pix para reservar**, ligue o sinal, escolha uma porcentagem do valor ou um valor fixo, o prazo para mandar o comprovante e a sua chave Pix.' } },
                        {
                            steps: [
                                { title: { s: 'A cliente agenda pelo link', p: 'A cliente faz o pedido pelo link' }, text: { s: 'O horário fica reservado como Pendente, e a tela mostra a sua chave Pix, o valor do sinal e até quando pagar.', p: 'O pedido fica reservado como Pendente, e a tela mostra a sua chave Pix, o valor do sinal e até quando pagar.' } },
                                { title: 'Ela manda o comprovante', text: 'Foto ou PDF, na mesma tela. Você recebe um aviso no celular.' },
                                { title: 'Você confere e confirma', text: 'No detalhe do atendimento, toque em **Ver comprovante**, confira no banco e toque em **Confirmar sinal**. Se não caiu, **Não recebi**: ela vê o aviso e pode mandar de novo.' },
                            ],
                        },
                        { tip: { s: 'Sem comprovante no prazo, o horário volta a ficar livre sozinho. Com comprovante enviado, ele espera a sua conferência. O sinal sai do valor a receber no fim do atendimento.', p: 'Sem comprovante no prazo, o pedido é cancelado sozinho. Com comprovante enviado, ele espera a sua conferência. O sinal sai do valor a receber na entrega.' } },
                        { p: 'O sinal vale para o que chega pelo link; o que você lança no painel não pede sinal. Se a sua conta do Mercado Pago estiver conectada no Pix pelo site, o Pix automático vale no lugar deste.' },
                    ],
                },
                {
                    id: 'abertura-da-agenda',
                    title: 'Até quando a agenda abre',
                    blocks: [
                        { p: 'Em **Configurações → Agendamento → Como a agenda abre para os clientes**, você escolhe um de dois jeitos:' },
                        {
                            list: [
                                '**Sempre os próximos dias**: "agendar com até 30 dias", por exemplo. Todo dia abre mais um dia lá na frente.',
                                '**Um mês de cada vez**: o mês seguinte abre num dia e hora fixos, como dia 20 às 9h. Bom para quem monta a escala do mês.',
                            ],
                        },
                        { image: 'painel-abertura-agenda', caption: 'Um mês de cada vez: o dia, a hora e se abre sozinho.' },
                        { p: 'No modo por mês, a abertura pode ser sozinha ou esperar você confirmar. Esperando, você recebe um aviso no celular no dia e o mês só abre quando você toca em **Abrir agora**. O botão também serve para abrir antes.' },
                        { tip: 'Na página, o mês fechado aparece apagado, com o aviso "Agenda de dezembro abre dia 20/11 às 09:00". A hora segue o fuso do seu negócio e aparece para o cliente já no fuso dele. Pelo painel, você agenda qualquer data.' },
                    ],
                },
            ],
        },
        {
            id: 'especialidades',
            title: 'Para cada tipo de negócio',
            modes: ['s'],
            sections: [
                {
                    id: 'orcamento',
                    title: 'Tatuagem e trabalho sob medida',
                    modes: ['s'],
                    blocks: [
                        { p: 'Quando cada trabalho tem um tamanho e um valor, o serviço pede orçamento antes. A pessoa conta a ideia e manda as referências, você responde com o valor e o tempo, e ela só vê os horários em que a sessão inteira cabe na sua agenda.' },
                        {
                            gallery: [
                                { image: 'vitrine/tatuagem-pedido', caption: 'O pedido: ideia, local do corpo, tamanho, cor e fotos.' },
                                { image: 'vitrine/tatuagem-sinal', caption: 'O sinal: horário reservado, chave Pix e o comprovante.' },
                                { image: 'vitrine/tatuagem-rascunho', caption: 'O rascunho: a pessoa aprova ou pede ajuste.' },
                            ],
                        },
                        {
                            list: [
                                '**Cada pedido na etapa certa**: novo, aguardando sinal, conferir comprovante, fazer rascunho, rascunho enviado e pronto para a sessão.',
                                '**Sinal que segura o horário**: sem o sinal no prazo, o horário volta a ficar livre sozinho. Com o comprovante enviado, ele espera você conferir no banco.',
                                '**Várias sessões**: o valor se divide entre as sessões, e a pessoa marca uma de cada vez.',
                            ],
                        },
                        { tip: 'O Marcaí não acessa o seu banco: a palavra final sobre o comprovante é sua.' },
                    ],
                },
                {
                    id: 'domicilio',
                    title: 'Atendimento a domicílio',
                    modes: ['s'],
                    blocks: [
                        { p: 'Em **Configurações → A domicílio**, cadastre as regiões que atende, com o tempo para chegar em cada uma e uma taxa, se quiser. A cliente escolhe a região e informa o endereço, e a página só oferece horários em que dá tempo de você chegar.' },
                        {
                            gallery: [
                                { image: 'vitrine/domicilio-onde-escuro', caption: 'No local ou em casa, com a região e a taxa.' },
                                { image: 'vitrine/domicilio-dados-escuro', caption: 'O endereço e o ponto de referência.' },
                            ],
                        },
                        {
                            list: [
                                'Sem mapa e sem cálculo de rota: o tempo de cada região é você quem define.',
                                'Cada serviço do seu jeito: só no local, só em casa, ou a cliente escolhe.',
                                'Na agenda do dia, o deslocamento aparece antes de cada visita, com o endereço e o botão Mapa.',
                            ],
                        },
                    ],
                },
                {
                    id: 'arena',
                    title: 'Arena e quadras',
                    modes: ['s'],
                    blocks: [
                        { p: 'Beach tennis, vôlei, futevôlei ou society: o jogador escolhe a quadra, o dia e o horário livre pelo celular. Cada quadra é uma unidade, com a própria agenda: reservar a Quadra 1 às 19h não ocupa a Quadra 2.' },
                        {
                            gallery: [
                                { image: 'vitrine/arena-quadra', caption: 'A quadra, com a descrição.' },
                                { image: 'vitrine/arena-horario', caption: 'Só os horários livres daquela quadra.' },
                            ],
                        },
                        { list: ['Locação de 1h, 1h30 ou 2h, aula particular ou em grupo, cada uma com o seu tempo e o seu preço.', 'Turma fixa: o mesmo horário toda semana, marcado de uma vez pelo painel.'] },
                    ],
                },
            ],
        },
        {
            id: 'clientes-e-vendas',
            title: 'Clientes e vendas',
            sections: [
                {
                    id: 'clientes',
                    title: 'Conheça os seus clientes',
                    blocks: [
                        { p: { s: 'Quem marcou vira cliente sozinho. Você vê a última visita, quantas vezes veio e quanto gastou, e descobre quem parou de vir.', p: 'Quem pediu vira cliente sozinho. Você vê o último pedido, quantas vezes pediu e quanto gastou, e descobre quem parou de pedir.' } },
                        { image: { s: 'vitrine/painel-clientes-escuro', p: 'pedidos-clientes' }, caption: 'Clientes.' },
                        {
                            list: [
                                { s: '**Quem sumiu, você chama**: um filtro mostra quem não aparece há 15, 30, 60 ou 90 dias, ou no prazo que você escolher em "Outro prazo" (20 dias para quem faz manutenção, por exemplo), e o botão abre o WhatsApp com uma mensagem de volta pronta.', p: '**Quem sumiu, você chama**: um filtro mostra quem não pede há 15, 30, 60 ou 90 dias, ou no prazo que você escolher em "Outro prazo", e o botão abre o WhatsApp com uma mensagem de volta pronta.' },
                                { s: 'A ficha guarda o histórico e as suas observações. As observações aparecem no topo do detalhe de cada atendimento e a agenda do dia marca "Tem observação", só para você, para lembrar de uma alergia ou preferência na hora de atender.', p: 'A ficha guarda o histórico e as suas observações. As observações aparecem no topo do detalhe de cada pedido, só para você.' },
                                'Família no mesmo telefone: quem marca para o filho com o próprio número tem cada um com a sua ficha.',
                                'O mesmo telefone digitado de jeitos diferentes continua sendo o mesmo cliente.',
                            ],
                        },
                        { tip: 'A lista de clientes pertence ao seu negócio. Só você vê: a sua equipe não enxerga esta tela, e ninguém de outro negócio tem acesso.' },
                    ],
                },
                {
                    id: 'assinaturas',
                    title: 'Assinaturas: o cliente fiel paga por mês',
                    blocks: [
                        { p: { s: 'Crie planos como "4 manicures por R$ 120" ou "barba à vontade". Quem assina marca como sempre, e o atendimento já entra coberto. Você sabe quanto vai entrar antes de o mês começar.', p: 'Crie planos como "4 bolos por mês" ou "8 pães por mês". O pedido de quem assina já entra coberto, e o cliente fiel pode ter um pedido que chega sozinho toda semana.' } },
                        { image: { s: 'painel-assinantes', p: 'pedidos-assinantes' }, caption: 'Os assinantes, com o uso do mês.' },
                        {
                            list: {
                                s: [
                                    '**Do seu jeito**: um número de vezes por mês ou por semana, um pacote de atendimentos, ou à vontade, com os serviços que você escolher.',
                                    '**Enche o horário vazio**: o plano pode valer só em alguns dias e horários, como terça a quinta até as 16h. Fora deles, o atendimento é cobrado normalmente.',
                                    '**Horário fixo garantido**: a quinta às 14h da assinante fica reservada até ela cancelar, e cada mês é confirmado quando a mensalidade é paga.',
                                    '**Mensalidade organizada**: você cobra pelo WhatsApp com a mensagem pronta e marca como paga. Sem pagamento em 5 dias, a assinatura é encerrada sozinha, e você é avisado antes.',
                                ],
                                p: [
                                    '**Conta por item**: um pedido com 3 bolos usa 3 do mês. O que passar do saldo é cobrado normalmente.',
                                    '**Entrega inclusa**, se você quiser: o pedido da assinatura não paga a taxa.',
                                    '**Pedido fixo**: "toda sexta, 2 pães caseiros, entrega às 10h". O sistema cria o pedido da semana sozinho; se a janela estiver cheia, você é avisado.',
                                    '**Mensalidade organizada**: você cobra pelo WhatsApp com a mensagem pronta e marca como paga. Sem pagamento em 5 dias, a assinatura é encerrada sozinha.',
                                ],
                            },
                        },
                        { image: { s: 'servico-assinatura', p: 'produto-assinatura' }, phone: true, caption: 'Na sua página, o convite para assinar.' },
                        { tip: 'A página sempre mostra o preço normal e nunca revela se um telefone é de assinante. Quem assina é inscrito por você, no painel.' },
                    ],
                },
                {
                    id: 'promocoes',
                    title: 'Promoções e cupons',
                    blocks: [
                        { p: 'Dia das Mães, Black Friday, Natal: você escolhe o desconto e o período, e a página mostra o preço riscado sozinha. Acabou o período, volta ao normal.' },
                        { image: { s: 'painel-promocao', p: 'pedidos-promocao' }, caption: 'Uma promoção nova.' },
                        {
                            list: [
                                'Percentual ou valor fixo, em tudo ou só no que você escolher.',
                                { s: 'Vale para quem agenda no período ou para quem marca para o período: você decide.', p: 'Vale para quem pede no período ou para quem recebe no período: você decide.' },
                                'Automática ou com cupom: crie um código para o Instagram e veja quantos vieram por ele.',
                                'Limite de usos, se quiser: "só as 20 primeiras". Esgotou, some da página.',
                            ],
                        },
                        { image: { s: 'servico-cupom', p: 'produto-promocao' }, phone: true, caption: { s: 'O cupom aplicado no fim do agendamento.', p: 'O desconto no resumo do pedido.' } },
                    ],
                },
                {
                    id: 'a-receber-e-relatorios',
                    title: 'A receber e relatórios',
                    blocks: [
                        { p: { s: '**A receber** mostra o que já foi atendido e não foi pago. Cobre pelo WhatsApp com a mensagem pronta e marque como pago: Pix, dinheiro, cartão. No fim do dia, o sistema lembra do que ficou em aberto.', p: '**A receber** mostra o que já foi entregue e não foi pago. Cobre pelo WhatsApp com a mensagem pronta e marque como pago: Pix, dinheiro, cartão. No fim do dia, o sistema lembra do que ficou em aberto.' } },
                        { image: { s: 'vitrine/painel-cobrancas-escuro', p: 'pedidos-cobrancas' }, caption: 'A receber.' },
                        { p: { s: '**Relatórios**: escolha hoje, os últimos 7 dias, este mês ou o mês passado. Você vê o faturamento, os atendimentos, o ticket médio e os cancelamentos, cada um comparado com o período anterior, o gráfico dia a dia e de onde veio o dinheiro: por serviço, por profissional e por forma de pagamento.', p: '**Relatórios**: escolha hoje, os últimos 7 dias, este mês ou o mês passado. Você vê o faturamento, os pedidos, o ticket médio e os cancelamentos, cada um comparado com o período anterior, o gráfico dia a dia e de onde veio o dinheiro: por produto e por forma de pagamento.' } },
                        { image: { s: 'vitrine/painel-relatorios', p: 'pedidos-relatorios' }, caption: 'Relatórios.' },
                        { h: 'Para a contabilidade' },
                        {
                            list: [
                                { s: '**Baixar planilha**: escolha o mês ou o ano e baixe o que entrou, um atendimento concluído ou uma mensalidade paga por linha, com valor, forma de pagamento e data do pagamento. Abre no Excel e vai sem nome nem telefone de cliente.', p: '**Baixar planilha**: escolha o mês ou o ano e baixe o que entrou, um pedido entregue ou uma mensalidade paga por linha, com valor, forma de pagamento e data do pagamento. Abre no Excel e vai sem nome nem telefone de cliente.' },
                                '**Relatório mensal (MEI)**: o relatório mensal das receitas brutas no modelo que o MEI preenche e guarda todo mês, já com o total do mês. Toque em **Salvar em PDF** e mande para o seu contador.',
                            ],
                        },
                        { tip: 'Conta o que foi marcado como concluído e as mensalidades marcadas como pagas. O Marcaí não emite nota fiscal: as linhas "com" e "sem documento fiscal" do relatório ficam para você preencher.' },
                    ],
                },
            ],
        },
        {
            id: 'equipe-e-ajustes',
            title: 'Equipe e ajustes',
            sections: [
                {
                    id: 'equipe',
                    title: 'Cada pessoa com o seu acesso',
                    blocks: [
                        { p: { s: 'Chega de senha única no balcão. Em **Equipe**, cada pessoa ganha o próprio acesso. Quem é ligado a um profissional vê a própria agenda; a recepção vê a agenda inteira. Faturamento, clientes e configurações ficam só com você.', p: 'Em **Equipe**, cada pessoa ganha o próprio acesso e acompanha os pedidos. Faturamento, clientes e configurações ficam só com você.' } },
                        { image: { s: 'vitrine/painel-equipe', p: 'pedidos-equipe' }, caption: 'Equipe.' },
                        {
                            gallery: [
                                { image: { s: 'funcionario-mobile', p: 'pedidos-mobile' }, caption: { s: 'A agenda do profissional no celular dele.', p: 'Os pedidos do dia no celular.' } },
                                { image: 'comunicado-mobile', caption: 'Um comunicado para a equipe.' },
                            ],
                        },
                        {
                            list: [
                                '**Comunicados**: escala do feriado, meta da semana, aviso de reunião. Mande para todos ou para quem escolher, com imagens; chega no celular de cada um, e você vê quem já leu.',
                                '**Histórico**: quem criou, mudou ou cancelou cada coisa, e quando.',
                                'Todo mundo pode pôr foto no próprio acesso, em Minha conta.',
                            ],
                        },
                    ],
                },
                {
                    id: 'configuracoes',
                    title: 'Você ajusta tudo, sem pedir para ninguém',
                    blocks: [
                        { image: { s: 'painel-configuracoes', p: 'pedidos-configuracoes' }, caption: 'Configurações.' },
                        {
                            list: {
                                s: [
                                    '**Horários**: mais de um período por dia, com intervalo de almoço.',
                                    '**Agendamento**: intervalo entre horários, antecedência mínima, até quando a agenda abre, lembrete e Sem preferência.',
                                    '**WhatsApp**: as mensagens prontas com o seu jeito de falar; nome, data e hora se preenchem sozinhos.',
                                    '**Aparência**: logotipo e cores. O sistema garante que o texto continue legível em qualquer cor.',
                                    '**Unidades**: cada uma com a própria agenda, e o cliente escolhe onde quer ser atendido.',
                                    '**Módulos**: desligue o que não usa, como assinaturas, promoções ou avaliações, e o menu fica mais limpo. Nada é apagado.',
                                ],
                                p: [
                                    '**Horários** e **regras**: pedidos por janela, retirada e entrega, taxa.',
                                    '**WhatsApp**: as mensagens prontas do seu jeito; os itens, a entrega, o dia e a hora se preenchem sozinhos.',
                                    '**Aparência**: logotipo e cores. O sistema garante que o texto continue legível em qualquer cor.',
                                    '**Mais de um ponto**: cada endereço com os próprios pedidos, e o cliente escolhe onde retirar.',
                                    '**Módulos**: desligue o que não usa, como assinaturas, promoções ou avaliações, e o menu fica mais limpo. Nada é apagado.',
                                ],
                            },
                        },
                        { image: { s: 'painel-whatsapp', p: 'pedidos-whatsapp' }, caption: 'As mensagens do WhatsApp.' },
                        { tip: 'No celular, instale o painel na tela de início e ligue os avisos pelo sino: eles chegam mesmo com o navegador fechado.' },
                    ],
                },
                {
                    id: 'perguntas',
                    title: 'Perguntas frequentes',
                    blocks: [
                        {
                            faq: [
                                { q: 'Preciso instalar alguma coisa?', a: 'Não. Funciona no navegador do celular e do computador. Se quiser, você instala na tela de início como um aplicativo.' },
                                { q: 'Meu cliente precisa criar conta ou baixar aplicativo?', a: 'Não. Ele abre o seu link, escolhe e informa nome e telefone.' },
                                { q: 'O sistema manda mensagem sozinho para o cliente?', a: 'Não. A mensagem sai do seu WhatsApp, já pronta, com um toque seu. Você não paga nada a mais por mensagem, e o cliente reconhece o seu número.' },
                                { q: { s: 'Consigo marcar pelo painel quem me chama no WhatsApp?', p: 'Consigo anotar o pedido que chega pelo WhatsApp?' }, a: { s: 'Sim, e dá para marcar um pacote de várias semanas de uma vez.', p: 'Sim. Você lança pelo painel com os itens, retirada ou entrega e a janela, e ele entra na lista junto com os que vieram pelo link.' } },
                                { q: { s: 'Dá para vender pacote mensal?', p: 'Dá para vender assinatura, tipo "4 bolos por mês"?' }, a: 'Sim, por Assinaturas. O sistema controla o uso e as mensalidades.' },
                                { q: 'Preciso usar tudo isso?', a: 'Não. Em Módulos você desliga o que não usa e liga de novo quando quiser, sem perder nada.' },
                                { q: 'E se eu tiver funcionários?', a: 'Cada um tem o próprio acesso. Você controla o que eles veem, e o faturamento fica só com você.' },
                                { q: 'E os dados dos meus clientes?', a: 'São do seu negócio. Ficam em servidor no Brasil, só você acessa, e a [política de privacidade](/privacidade) explica como são tratados.' },
                                { q: 'Quanto custa?', a: 'Os planos e os valores estão na [página inicial](/#planos). O primeiro mês é grátis.' },
                            ],
                        },
                    ],
                },
            ],
        },
    ],
}
