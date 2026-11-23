import { test, expect } from '@playwright/test'
import { tenant, signIn, watchForErrors, visit, expectNoSideScroll, expectDrawerHidden, expectNothingTruncated, expectRendered } from './support.js'

const phones = [375, 320]

const screens = [
    ['/painel/dashboard', 'Agenda do dia'],
    ['/painel/agendamentos', 'Agendamentos'],
    ['/painel/clientes', 'Clientes'],
    ['/painel/clube', 'Assinaturas'],
    ['/painel/promocoes', 'Promoções'],
    ['/painel/comunicados', 'Comunicados'],
    ['/painel/servicos', 'Serviços'],
    ['/painel/profissionais', 'Profissionais'],
    ['/painel/locais', 'Locais'],
    ['/painel/cobrancas', 'A receber'],
    ['/painel/bloqueios', 'Férias e bloqueios'],
    ['/painel/relatorios', 'Relatórios'],
    ['/painel/avaliacoes', 'Avaliações'],
    ['/painel/configuracoes', 'Configurações'],
    ['/painel/divulgar', 'Divulgar'],
    ['/painel/equipe', 'Equipe'],
    ['/painel/historico', 'Histórico'],
    ['/painel/assistente', 'Marcaí IA'],
    ['/painel/ajuda', 'Ajuda'],
]

const ownerOnly = [
    '/painel/divulgar',
    '/painel/clientes',
    '/painel/clube',
    '/painel/clube/novo',
    '/painel/promocoes',
    '/painel/promocoes/nova',
    '/painel/comunicados',
    '/painel/comunicados/novo',
    '/painel/servicos',
    '/painel/profissionais',
    '/painel/locais',
    '/painel/cobrancas',
    '/painel/bloqueios',
    '/painel/relatorios',
    '/painel/avaliacoes',
    '/painel/configuracoes',
    '/painel/equipe',
    '/painel/historico',
]

test.describe('painel do cliente', () => {
    test('o menu lateral esta inteiro', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

        const links = page.locator('aside nav a')

        await expect(
            links,
            'o menu lateral perdeu itens — foi assim que o painel de todos os clientes quebrou'
        ).toHaveCount(20)

        await expect(page.locator('[data-help-link]')).toHaveAttribute('href', /\/painel\/ajuda#agenda-do-dia$/)
        await page.locator('[data-help-link]').click()
        await page.waitForURL(/\/painel\/ajuda#agenda-do-dia$/)
        await expect(page.locator('#agenda-do-dia')).toBeInViewport()
        await expect(page.locator('aside nav a', { hasText: 'Agenda do dia' })).toBeVisible()

        for (const label of ['Agenda do dia', 'Configurações', 'Relatórios', 'Equipe', 'Clientes', 'Assinaturas', 'Comunicados']) {
            await expect(page.locator('aside nav').getByText(label, { exact: true })).toBeVisible()
        }

        expect(errors).toEqual([])
    })

    test('a cor da marca do cliente chega na tela', async ({ page }) => {
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

        const brand = await page.evaluate(() =>
            getComputedStyle(document.querySelector('[style*="--brand"]')).getPropertyValue('--brand').trim()
        )

        expect(brand, 'a variavel --brand sumiu: o painel perdeu a identidade do cliente').toMatch(/^#|rgb/)
    })

    test('todas as telas do painel abrem sem erro', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

        for (const [path, heading] of screens) {
            errors.length = 0
            await visit(page, tenant('barbearia', path), errors)
            await expect(page.locator('h1, h2').first()).toBeVisible()
            expect(await page.locator('#app').innerText()).toContain(heading)
        }
    })

    for (const width of phones) {
        test(`o painel nao rola para o lado nem corta texto em ${width}px`, async ({ page }) => {
            await page.setViewportSize({ width, height: 812 })
            await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

            for (const [path] of screens) {
                await page.goto(tenant('barbearia', path), { waitUntil: 'networkidle' })
                await expectNoSideScroll(page)
                await expectDrawerHidden(page)
                await expectNothingTruncated(page, `em ${path} a ${width}px`)
            }
        })

        test(`as telas do funcionario nao cortam texto em ${width}px`, async ({ page }) => {
            await page.setViewportSize({ width, height: 812 })
            await signIn(page, tenant('barbearia'), 'rodrigo@agenda.local')

            for (const path of ['/painel/dashboard', '/painel/agendamentos', '/painel/minha-conta']) {
                await page.goto(tenant('barbearia', path), { waitUntil: 'networkidle' })
                await expectNoSideScroll(page)
                await expectNothingTruncated(page, `em ${path} a ${width}px`)
            }
        })
    }

    test('a agenda do dia mostra o titulo inteiro em 390px', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/dashboard'), { waitUntil: 'networkidle' })

        const title = page.locator('header h1')

        await expect(title).toHaveText('Agenda do dia')

        const fits = await title.evaluate((node) => {
            const box = node.getBoundingClientRect()

            return node.scrollWidth <= node.clientWidth && box.left >= 0 && box.right <= window.innerWidth
        })

        expect(fits, 'o titulo da agenda nao cabe inteiro no cabecalho').toBe(true)
        await expectNothingTruncated(page, 'na agenda do dia a 390px')
    })

    test('a agenda do dia agrupa horarios livres seguidos no celular e abre um a um', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

        const day = new Date()
        day.setDate(day.getDate() + 60)

        while (day.getDay() !== 3) {
            day.setDate(day.getDate() + 1)
        }

        const date = `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`

        await page.goto(tenant('barbearia', `/painel/dashboard?date=${date}`), { waitUntil: 'networkidle' })

        await expect(page.locator('[data-kpi-strip]'), 'a faixa de numeros do celular sumiu').toBeVisible()
        await expect(page.locator('[data-free-run]').first(), 'os horarios livres seguidos nao foram agrupados').toBeVisible()
        await expect(page.locator('[data-book-slot]')).toHaveCount(0)

        await page.locator('[data-free-run] button').first().click()

        expect(await page.locator('[data-book-slot]').count(), 'a faixa nao abriu os horarios').toBeGreaterThan(2)
        await expectNoSideScroll(page)
        await expectNothingTruncated(page, 'na agenda agrupada a 390px')

        await page.setViewportSize({ width: 1440, height: 900 })
        await expect(page.locator('[data-kpi-strip]'), 'a faixa do celular apareceu no computador').toBeHidden()
    })

    test('a lista de agendamentos nao repete a situacao: o seletor so oferece as outras', async ({ page }) => {
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/agendamentos?periodo=anteriores'), { waitUntil: 'networkidle' })

        const selects = page.locator('[data-status-change]')

        expect(await selects.count(), 'a lista de anteriores veio vazia').toBeGreaterThan(0)

        for (const index of [0, 1, 2]) {
            const options = await selects.nth(index).locator('option').allTextContents()

            expect(options[0]).toBe('Alterar situação')
            expect(options.length, 'o seletor repete a situacao atual').toBe(4)
        }
    })

    test('cancelar pelo seletor da lista pede confirmacao e recusar nao muda nada', async ({ page }) => {
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/agendamentos?periodo=anteriores'), { waitUntil: 'networkidle' })

        const row = page.locator('.surface-row').filter({ has: page.locator('[data-status-change] option', { hasText: 'Cancelado' }) }).first()
        const before = await row.innerText()
        const messages = []

        page.on('dialog', async (dialog) => {
            messages.push(dialog.message())
            await dialog.dismiss()
        })

        await row.locator('[data-status-change]').selectOption({ label: 'Cancelado' })
        await page.waitForTimeout(800)

        expect(messages.length, 'o cancelamento nao pediu confirmacao').toBe(1)
        expect(messages[0]).toContain('Cancelar')
        expect(await row.locator('[data-status-change]').inputValue(), 'o seletor nao voltou ao texto de acao').toBe('')
        expect(await row.innerText(), 'a situacao mudou mesmo recusando').toBe(before)
    })

    test('na agenda do dia o proximo passo fica a vista e o resto vai para Mais, e cancelar pede confirmacao', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/dashboard?date=2026-10-21'), { waitUntil: 'networkidle' })

        const more = page.locator('[data-more-actions]').first()
        const card = page.locator('.surface-row').filter({ has: more }).first()
        const before = await card.innerText()

        const tops = await more.evaluate((node) => [...node.parentElement.parentElement.children].map((child) => Math.round(child.getBoundingClientRect().top)))

        expect(new Set(tops).size, 'os botoes do atendimento nao cabem numa linha so').toBe(1)
        await expect(card.getByRole('button', { name: 'Cancelar', exact: true }), 'o Cancelar voltou para a linha de botoes').toHaveCount(0)

        await more.click()
        await expect(page.locator('[data-more-menu]')).toBeVisible()
        await page.keyboard.press('Escape')
        await expect(page.locator('[data-more-menu]'), 'Esc nao fechou o menu').toBeHidden()

        const messages = []

        page.on('dialog', async (dialog) => {
            messages.push(dialog.message())
            await dialog.dismiss()
        })

        await more.evaluate((node) => window.scrollBy(0, node.getBoundingClientRect().top - 130))
        await more.click()

        const menu = await page.locator('[data-more-menu]').boundingBox()

        expect(menu.y, 'o menu abriu escondido atras do cabecalho').toBeGreaterThan(72)
        expect(menu.y + menu.height, 'o menu passou da borda da tela').toBeLessThan(844)
        await page.keyboard.press('Escape')

        await more.click()
        await page.getByRole('menuitem', { name: 'Cancelar' }).click()
        await page.waitForTimeout(800)

        expect(messages.length, 'o cancelamento da agenda nao pediu confirmacao').toBe(1)
        expect(messages[0]).toContain('Cancelar o')
        expect(await card.innerText(), 'a situacao mudou mesmo recusando').toBe(before)
        await expectNoSideScroll(page)
    })

    test('no celular, A receber tem a faixa de numeros e um so botao de atualizar', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/cobrancas'), { waitUntil: 'networkidle' })

        await expect(page.locator('[data-kpi-strip]')).toBeVisible()
        await expect(page.getByRole('button', { name: 'Atualizar', exact: true }).filter({ visible: true }), 'o botao de atualizar apareceu duas vezes').toHaveCount(1)
        await expectNoSideScroll(page)
    })

    test('no celular, os botoes de icone das listas mostram o texto e nenhum ficou sem nome', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

        for (const path of ['/painel/servicos', '/painel/profissionais', '/painel/locais', '/painel/equipe', '/painel/promocoes']) {
            await page.goto(tenant('barbearia', path), { waitUntil: 'networkidle' })

            const actions = page.locator('[data-row-action]')

            if ((await actions.count()) === 0) {
                continue
            }

            for (const node of await actions.all()) {
                await expect(node, `acao sem nome em ${path}`).toHaveAttribute('aria-label', /\S/)
                expect((await node.innerText()).trim(), `acao sem texto visivel no celular em ${path}`).not.toBe('')
            }

            await expectNoSideScroll(page)
        }
    })

    test('no celular, cada produto do novo pedido cabe numa linha so', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('cookies'), 'cookies@agenda.local')
        await page.goto(tenant('cookies', '/painel/pedidos/novo'), { waitUntil: 'networkidle' })

        const row = page.locator('[data-product]').first()
        const box = await row.boundingBox()
        const buttons = await row.locator('button').evaluateAll((nodes) => nodes.map((node) => Math.round(node.getBoundingClientRect().top)))

        expect(box.height, 'o produto voltou a ocupar duas linhas').toBeLessThan(100)
        expect(new Set(buttons).size).toBe(1)
        await expectNoSideScroll(page)
    })

    test('teclado e leitor de tela: link para pular ao conteudo e menu lateral fechado fora da ordem de Tab', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/dashboard'), { waitUntil: 'networkidle' })

        await page.keyboard.press('Tab')
        expect(await page.evaluate(() => document.activeElement.innerText.trim()), 'o primeiro Tab nao e o link de pular').toBe('Pular para o conteúdo')

        const reachable = await page.evaluate(() => [...document.querySelectorAll('aside a, aside button')].filter((node) => getComputedStyle(node).visibility !== 'hidden').length)

        expect(reachable, 'o menu lateral fechado ainda aparece na ordem de Tab e para o leitor de tela').toBe(0)

        await page.keyboard.press('Enter')
        expect(await page.evaluate(() => document.activeElement.id), 'o link de pular nao levou ao conteudo').toBe('conteudo')

        await page.getByRole('button', { name: 'Abrir menu' }).click()
        await page.waitForTimeout(400)
        expect(await page.locator('aside a').first().isVisible(), 'o menu aberto nao ficou acessivel').toBe(true)
    })

    test('teclado: o menu Mais abre no primeiro item, anda com as setas e o Esc devolve o foco ao botao', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

        const tomorrow = new Date()
        tomorrow.setDate(tomorrow.getDate() + 1)

        const date = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}`

        await page.goto(tenant('barbearia', `/painel/dashboard?date=${date}`), { waitUntil: 'networkidle' })

        const more = page.locator('.surface-row').filter({ hasText: 'Pendente' }).locator('[data-more-actions]').first()
        const focused = () => page.evaluate(() => document.activeElement.innerText.trim() || document.activeElement.getAttribute('aria-label'))

        await more.focus()
        await page.keyboard.press('Enter')
        await expect(page.locator('[data-more-menu]')).toBeVisible()
        expect(await focused(), 'o foco nao foi para o primeiro item').toBe('Concluir')

        await page.keyboard.press('ArrowDown')
        expect(await focused()).toBe('Cancelar')
        await page.keyboard.press('ArrowDown')
        expect(await focused(), 'as setas nao voltam ao primeiro item').toBe('Concluir')

        await page.keyboard.press('Escape')
        await expect(page.locator('[data-more-menu]')).toBeHidden()
        expect(await page.evaluate(() => document.activeElement.hasAttribute('data-more-actions')), 'o Esc perdeu o foco').toBe(true)

        await page.keyboard.press('Enter')
        await page.keyboard.press('Tab')
        await page.keyboard.press('Tab')
        await expect(page.locator('[data-more-menu]'), 'o menu ficou aberto depois de sair dele com Tab').toBeHidden()
    })

    test('leitor de tela: a faixa de numeros le o rotulo e o valor juntos e o dia escolhido e anunciado', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/dashboard?date=2026-10-21'), { waitUntil: 'networkidle' })

        const strip = page.locator('[data-kpi-strip]')

        expect(await strip.locator('dt').count(), 'a faixa perdeu os rotulos (dt)').toBeGreaterThan(1)
        expect(await strip.locator('dt').first().evaluate((node) => node.nextElementSibling.tagName), 'o valor nao vem depois do rotulo').toBe('DD')
        await expect(page.locator('button[aria-pressed="true"]').filter({ hasText: '21' }), 'o dia escolhido nao e anunciado').toHaveCount(1)
    })

    test('Sua semana separa as frases: depois do ponto vem um espaco antes dos cancelamentos', async ({ page }) => {
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/dashboard'), { waitUntil: 'networkidle' })

        const text = await page.locator('[data-week-summary] p').last().evaluate((node) => node.textContent.replace(/\s+/g, ' '))

        expect(text, 'a frase dos cancelamentos colou no ponto anterior').not.toMatch(/\)\.\d/)
        expect(text, 'o link Ver relatorios colou na frase anterior').not.toMatch(/\.Ver relat/)
        expect(text).toMatch(/\)\. \d+ cancelamentos? no período\. Ver relatórios/)
    })

    test('o funcionario ve so a agenda, os agendamentos e a propria conta', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, tenant('barbearia'), 'rodrigo@agenda.local')
        await expectRendered(page)

        await expect(
            page.locator('aside nav a'),
            'o menu do funcionario mudou: agenda, agendamentos, minha conta, pagina publica e ajuda'
        ).toHaveCount(5)

        for (const label of ['Agenda do dia', 'Agendamentos', 'Minha conta']) {
            await expect(page.locator('aside nav').getByText(label, { exact: true })).toBeVisible()
        }

        await expect(page.locator('aside nav').getByText('Configurações', { exact: true })).toHaveCount(0)
        await expect(page.locator('aside nav').getByText('Clientes', { exact: true })).toHaveCount(0)
        await expect(page.locator('aside nav').getByText('Comunicados', { exact: true })).toHaveCount(0)

        for (const path of ['/painel/dashboard', '/painel/agendamentos', '/painel/minha-conta']) {
            errors.length = 0
            await visit(page, tenant('barbearia', path), errors)
        }
    })

    test('o funcionario abre o comunicado pelo sino e a rolagem destrava ao fechar', async ({ page }) => {
        const errors = watchForErrors(page)

        await page.setViewportSize({ width: 375, height: 812 })
        await signIn(page, tenant('barbearia'), 'rodrigo@agenda.local')
        await expectRendered(page)

        await page.locator('header button[title*="otificações"]').click()

        const item = page.locator('[data-announcement]').filter({ hasText: 'Sábado abrimos às 8h' })

        await expect(item, 'o comunicado da barbearia nao chegou no sino do funcionario').toBeVisible()
        await item.click()

        const modal = page.locator('[data-announcement-modal]')

        await expect(modal).toBeVisible()
        await expect(modal).toContainText('Chegue às 7h45')
        expect(await page.evaluate(() => document.body.style.overflow), 'a modal nao travou a rolagem').toBe('hidden')
        await expectNoSideScroll(page)

        await modal.getByRole('button', { name: 'Fechar' }).last().click()

        await expect(modal).toHaveCount(0)
        expect(await page.evaluate(() => document.body.style.overflow), 'a rolagem ficou travada depois de fechar').toBe('')
        expect(errors).toEqual([])
    })

    test('o dono anexa imagens e o funcionario as ve na modal', async ({ page, browser }) => {
        const title = `Print de teste ${Math.random().toString(36).slice(2, 8)}`
        const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64')
        const gif = Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64')

        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')
        await page.goto(tenant('barbearia', '/painel/comunicados/novo'), { waitUntil: 'networkidle' })
        await page.getByPlaceholder(/Ex:/).first().fill(title)
        await page.locator('textarea').fill('Linha um\nLinha dois')
        await page.locator('[data-attachment-input]').setInputFiles([
            { name: 'tabela.png', mimeType: 'image/png', buffer: png },
            { name: 'animacao.gif', mimeType: 'image/gif', buffer: gif },
        ])
        await expect(page.locator('[data-attachment-preview]')).toHaveCount(2)
        await page.getByRole('button', { name: 'Enviar', exact: true }).click()
        await expect(page).toHaveURL(/\/painel\/comunicados$/)

        const staff = await browser.newContext({ viewport: { width: 375, height: 812 } })
        const staffPage = await staff.newPage()
        const errors = watchForErrors(staffPage)

        await signIn(staffPage, tenant('barbearia'), 'rodrigo@agenda.local')
        await staffPage.locator('header button[title*="otificações"]').click()
        await staffPage.locator('[data-announcement]').filter({ hasText: title }).click()

        const images = staffPage.locator('[data-announcement-modal] [data-announcement-attachments] img')

        await expect(images).toHaveCount(2)

        for (const image of await images.all()) {
            await expect.poll(() => image.evaluate((node) => node.complete && node.naturalWidth), 'a imagem do anexo nao carregou').toBeGreaterThan(0)
        }

        await expect(staffPage.locator('[data-announcement-modal]')).toContainText('Linha dois')
        await expectNoSideScroll(staffPage)
        expect(errors).toEqual([])
        await staff.close()

        page.once('dialog', (dialog) => dialog.accept())
        await page.locator('.surface-row').filter({ hasText: title }).getByTitle('Remover comunicado').click()
        await expect(page.getByText(title)).toHaveCount(0)
    })

    test('o funcionario toma 403 nas telas do dono, sem redirect', async ({ page }) => {
        await signIn(page, tenant('barbearia'), 'rodrigo@agenda.local')

        for (const path of ownerOnly) {
            const response = await page.goto(tenant('barbearia', path))

            expect(response.status(), `${path} deveria responder 403 para o funcionario`).toBe(403)
            expect(new URL(page.url()).pathname, `${path} redirecionou em vez de negar`).toBe(path)
        }
    })

    test('o painel em modo pedidos troca o vocabulario', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, tenant('cookies'), 'cookies@agenda.local')
        await expectRendered(page)

        await expect(page.locator('aside nav').getByText('Pedidos do dia', { exact: true })).toBeVisible()
        await expect(page.locator('aside nav').getByText('Assinaturas', { exact: true })).toBeVisible()

        await page.goto(tenant('cookies', '/painel/clube/novo'), { waitUntil: 'networkidle' })
        await expectRendered(page)
        await expect(page.getByText('Produtos cobertos', { exact: true })).toBeVisible()
        await expect(page.locator('[data-club-delivery]')).toBeVisible()
        expect(errors).toEqual([])
    })

    test('a confeitaria anota um pedido pelo painel, com carrinho', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, tenant('cookies'), 'cookies@agenda.local')
        await page.goto(tenant('cookies', '/painel/agendamentos'), { waitUntil: 'networkidle' })
        await page.getByRole('link', { name: /Novo pedido|^Novo$/ }).first().click()
        await page.waitForURL(/\/painel\/pedidos\/novo/)
        await expectRendered(page)

        const plus = page.getByRole('button', { name: 'Adicionar um' })
        await plus.nth(0).click()
        await plus.nth(0).click()
        await plus.nth(1).click()
        await expect(page.locator('[data-order-summary]')).toContainText('2x')

        const windows = page.locator('button:not([disabled])').filter({ hasText: /^\s*\d{2}:\d{2}/ })

        for (let day = 1; day <= 14; day++) {
            await page.locator('input[type=date]').fill(new Date(Date.now() + day * 86400000).toISOString().slice(0, 10))

            if (await windows.first().isVisible({ timeout: 3000 }).catch(() => false)) {
                break
            }
        }

        await windows.first().click()
        await page.getByPlaceholder('Nome de quem pediu').fill('Pedido do teste de fumaça')
        await page.locator('input[type=tel], input[inputmode=tel]').first().fill('11987650000')
        await page.getByRole('button', { name: 'Criar pedido' }).click()

        await page.waitForURL(/\/painel\/agendamentos$/)
        await expect(page.getByText(/Pedido \w{8} criado/)).toBeVisible()
        expect(errors).toEqual([])
    })

    for (const width of [375, 320]) {
        test(`o pedido pelo painel nao corta nem rola para o lado em ${width}px`, async ({ page }) => {
            await page.setViewportSize({ width, height: 844 })
            await signIn(page, tenant('cookies'), 'cookies@agenda.local')
            await page.goto(tenant('cookies', '/painel/pedidos/novo'), { waitUntil: 'networkidle' })
            await expectRendered(page)
            await expectNoSideScroll(page)
            await expectNothingTruncated(page, `em /painel/pedidos/novo (${width}px)`)
        })
    }
})
