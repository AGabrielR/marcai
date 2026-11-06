import { test, expect } from '@playwright/test'
import { central, tenant, signIn, watchForErrors, visit, expectNoSideScroll, expectDrawerHidden, expectNothingTruncated } from './support.js'

const adminScreens = [
    '/admin/dashboard',
    '/admin/tenants',
    '/admin/financeiro',
    '/admin/relatorios',
    '/admin/comunicados',
    '/admin/comunicados/novo',
    '/admin/saude',
    '/admin/acessos',
    '/admin/acessos?aba=registro',
    '/admin/acessos?aba=funil',
    '/admin/acessos?aba=alteracoes',
    '/admin/materiais',
    '/admin/prospeccao',
    '/admin/minha-conta',
]

const sellerScreens = [
    '/admin/guia-do-vendedor',
    '/admin/tenants',
    '/admin/materiais',
    '/admin/prospeccao',
    '/admin/minhas-vendas',
    '/admin/minha-conta',
]

test.describe('area do administrador', () => {
    test('todas as telas do administrador abrem sem erro', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, central(), 'admin@agenda.local')

        for (const path of adminScreens) {
            errors.length = 0
            await visit(page, central(path), errors)
        }
    })

    for (const width of [375, 320]) {
        test(`as telas do administrador nao rolam para o lado nem cortam texto em ${width}px`, async ({ page }) => {
            await page.setViewportSize({ width, height: 812 })
            await signIn(page, central(), 'admin@agenda.local')

            for (const path of adminScreens) {
                await page.goto(central(path), { waitUntil: 'networkidle' })
                await expectNoSideScroll(page)
                await expectDrawerHidden(page)
                await expectNothingTruncated(page, `em ${path} a ${width}px`)
            }
        })
    }
})

test.describe('acessos', () => {
    test('a lista de online muda sozinha quando alguem abre uma pagina', async ({ page, playwright }) => {
        await signIn(page, central(), 'admin@agenda.local')
        await page.goto(central('/admin/acessos'), { waitUntil: 'networkidle' })
        await expect(page.locator('[data-live]')).toContainText('Ao vivo', { timeout: 15000 })

        const visitor = await playwright.request.newContext()
        const tab = `fumaca${Date.now()}`

        await visitor.post(tenant('barbearia', '/presenca'), { data: { tab, path: '/' } })
        await expect(page.locator('[data-online-visitors]')).toContainText('Barbearia Navalha de Ouro', { timeout: 15000 })

        await visitor.post(tenant('barbearia', '/presenca/sair'), { form: { tab } })
        await visitor.dispose()
    })

    test('o contador de online no topo muda sozinho e leva para Acessos', async ({ page, browser }) => {
        await signIn(page, central(), 'admin@agenda.local')
        await page.goto(central('/admin/dashboard'), { waitUntil: 'networkidle' })

        const indicator = page.locator('[data-online-indicator]')
        await expect(indicator).toBeVisible()
        const before = Number(await indicator.innerText())

        const owner = await browser.newContext()
        const ownerPage = await owner.newPage()
        await signIn(ownerPage, tenant('personal'), 'personal@agenda.local')
        const tab = `fumaca${Date.now()}`
        await ownerPage.request.post(tenant('personal', '/presenca'), { data: { tab, path: '/painel/dashboard' } })

        await expect(indicator).toHaveText(String(before + 1), { timeout: 15000 })

        await ownerPage.request.post(tenant('personal', '/presenca/sair'), { form: { tab } })
        await expect(indicator).toHaveText(String(before), { timeout: 15000 })
        await owner.close()

        await indicator.click()
        await expect(page).toHaveURL(/\/admin\/acessos/)
    })

    test('o vendedor nao ve o contador de online', async ({ page }) => {
        await signIn(page, central(), 'vendedor@agenda.local')
        await page.goto(central('/admin/tenants'), { waitUntil: 'networkidle' })
        await expect(page.locator('[data-online-indicator]')).toHaveCount(0)
    })
})

test.describe('saude do sistema', () => {
    test('um erro provocado na pagina publica aparece em /admin/saude', async ({ page }) => {
        const message = `erro de fumaca ${Math.random().toString(36).slice(2, 8)}`

        await page.goto(tenant('barbearia'), { waitUntil: 'networkidle' })

        const sent = page.waitForResponse((response) => response.url().endsWith('/erros-do-navegador'))

        await page.evaluate((text) => {
            setTimeout(() => {
                throw new Error(text)
            })
        }, message)

        expect((await sent).status(), 'o endpoint de erros do navegador precisa aceitar sem login').toBe(204)

        await signIn(page, central(), 'admin@agenda.local')
        await page.goto(central('/admin/saude'), { waitUntil: 'networkidle' })

        const row = page.locator('[data-error-groups] a', { hasText: message })

        await expect(row).toBeVisible()
        await expect(row).toContainText('Navegador')
        await expect(row).toContainText('barbearia')

        await row.click()
        await expect(page.locator('[data-error-message]')).toHaveText(message)
    })
})

test.describe('area do vendedor', () => {
    test('o vendedor entra e ve as telas dele', async ({ page }) => {
        const errors = watchForErrors(page)

        await signIn(page, central(), 'vendedor@agenda.local')

        for (const path of sellerScreens) {
            errors.length = 0
            await visit(page, central(path), errors)
        }
    })

    for (const width of [375, 320]) {
        test(`as telas do vendedor nao rolam para o lado nem cortam texto em ${width}px`, async ({ page }) => {
            await page.setViewportSize({ width, height: 812 })
            await signIn(page, central(), 'vendedor@agenda.local')

            for (const path of sellerScreens) {
                await page.goto(central(path), { waitUntil: 'networkidle' })
                await expectNoSideScroll(page)
                await expectNothingTruncated(page, `em ${path} a ${width}px`)
            }
        })
    }

    test('o vendedor toma 403 no financeiro, sem tela preta', async ({ page }) => {
        await signIn(page, central(), 'vendedor@agenda.local')

        const response = await page.goto(central('/admin/financeiro'))

        expect(response.status(), 'o vendedor precisa tomar 403, nunca redirect').toBe(403)
    })
})
