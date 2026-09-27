import { test, expect } from '@playwright/test'
import { tenant, signIn, watchForErrors, visit, expectNoSideScroll, expectDrawerHidden, expectRendered } from './support.js'

const screens = [
    ['/painel/dashboard', 'Agenda do dia'],
    ['/painel/agendamentos', 'Agendamentos'],
    ['/painel/clientes', 'Clientes'],
    ['/painel/servicos', 'Serviços'],
    ['/painel/profissionais', 'Profissionais'],
    ['/painel/locais', 'Locais'],
    ['/painel/cobrancas', 'A receber'],
    ['/painel/bloqueios', 'Férias e bloqueios'],
    ['/painel/relatorios', 'Relatórios'],
    ['/painel/avaliacoes', 'Avaliações'],
    ['/painel/configuracoes', 'Configurações'],
    ['/painel/equipe', 'Equipe'],
]

const ownerOnly = [
    '/painel/clientes',
    '/painel/servicos',
    '/painel/profissionais',
    '/painel/locais',
    '/painel/cobrancas',
    '/painel/bloqueios',
    '/painel/relatorios',
    '/painel/avaliacoes',
    '/painel/configuracoes',
    '/painel/equipe',
]

test.describe('painel do cliente', () => {
    test('o menu lateral esta inteiro', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

        const links = page.locator('aside nav a')

        await expect(
            links,
            'o menu lateral perdeu itens — foi assim que o painel de todos os clientes quebrou'
        ).toHaveCount(13)

        for (const label of ['Agenda do dia', 'Configurações', 'Relatórios', 'Equipe', 'Clientes']) {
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

    test('o painel nao rola para o lado no celular', async ({ page }) => {
        await page.setViewportSize({ width: 375, height: 812 })
        await signIn(page, tenant('barbearia'), 'barbearia@agenda.local')

        for (const [path] of screens) {
            await page.goto(tenant('barbearia', path), { waitUntil: 'networkidle' })
            await expectNoSideScroll(page)
            await expectDrawerHidden(page)
        }
    })

    test('o funcionario ve so a agenda, os agendamentos e a propria conta', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, tenant('barbearia'), 'rodrigo@agenda.local')
        await expectRendered(page)

        await expect(
            page.locator('aside nav a'),
            'o menu do funcionario mudou: agenda, agendamentos, minha conta e pagina publica'
        ).toHaveCount(4)

        for (const label of ['Agenda do dia', 'Agendamentos', 'Minha conta']) {
            await expect(page.locator('aside nav').getByText(label, { exact: true })).toBeVisible()
        }

        await expect(page.locator('aside nav').getByText('Configurações', { exact: true })).toHaveCount(0)
        await expect(page.locator('aside nav').getByText('Clientes', { exact: true })).toHaveCount(0)

        for (const path of ['/painel/dashboard', '/painel/agendamentos', '/painel/minha-conta']) {
            errors.length = 0
            await visit(page, tenant('barbearia', path), errors)
        }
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
        expect(errors).toEqual([])
    })
})
