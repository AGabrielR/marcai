import { test, expect } from '@playwright/test'
import { central, signIn, watchForErrors, visit, expectNoSideScroll, expectDrawerHidden } from './support.js'

const adminScreens = [
    '/admin/dashboard',
    '/admin/tenants',
    '/admin/financeiro',
    '/admin/relatorios',
    '/admin/comunicados',
    '/admin/comunicados/novo',
    '/admin/minha-conta',
]

const sellerScreens = [
    '/admin/tenants',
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

    test('as telas do administrador nao rolam para o lado no celular', async ({ page }) => {
        await page.setViewportSize({ width: 375, height: 812 })
        await signIn(page, central(), 'admin@agenda.local')

        for (const path of adminScreens) {
            await page.goto(central(path), { waitUntil: 'networkidle' })
            await expectNoSideScroll(page)
            await expectDrawerHidden(page)
        }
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

    test('o vendedor toma 403 no financeiro, sem tela preta', async ({ page }) => {
        await signIn(page, central(), 'vendedor@agenda.local')

        const response = await page.goto(central('/admin/financeiro'))

        expect(response.status(), 'o vendedor precisa tomar 403, nunca redirect').toBe(403)
    })
})
