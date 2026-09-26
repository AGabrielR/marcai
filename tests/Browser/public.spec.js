import { test, expect } from '@playwright/test'
import { central, tenant, watchForErrors, expectNoSideScroll, expectRendered } from './support.js'

test.describe('telas publicas', () => {
    test('a landing comercial abre inteira', async ({ page }) => {
        const errors = watchForErrors(page)

        await page.goto(central('/'), { waitUntil: 'networkidle' })
        await expectRendered(page)

        await expect(page.getByText('Marca aí que a gente cuida do resto.')).toBeVisible()
        expect(errors).toEqual([])
    })

    test('a landing nao rola para o lado no celular', async ({ page }) => {
        await page.setViewportSize({ width: 375, height: 812 })
        await page.goto(central('/'), { waitUntil: 'networkidle' })
        await expectNoSideScroll(page)
    })

    test('o assistente de agendamento chega ate os horarios', async ({ page }) => {
        const errors = watchForErrors(page)

        await page.setViewportSize({ width: 375, height: 812 })
        await page.goto(tenant('barbearia', '/'), { waitUntil: 'networkidle' })
        await expectRendered(page)

        const hasSlots = async () => /\b\d{2}:\d{2}\b/.test(await page.locator('main').innerText())

        for (let step = 0; step < 6 && !(await hasSlots()); step++) {
            const option = page.locator('main button:not([disabled])').first()

            await expect(
                option,
                `o passo ${step + 1} do assistente nao ofereceu nenhuma opcao`
            ).toBeVisible()

            await option.click()
            await page.waitForTimeout(700)
        }

        expect(
            await hasSlots(),
            'o assistente nao chegou a oferecer horario nenhum — a agenda publica esta quebrada'
        ).toBe(true)

        expect(errors).toEqual([])
    })

    test('as paginas legais abrem nos dois contextos', async ({ page }) => {
        for (const url of [central('/termos'), central('/privacidade'), tenant('barbearia', '/privacidade')]) {
            const response = await page.goto(url, { waitUntil: 'networkidle' })
            expect(response.status(), `${url} respondeu ${response.status()}`).toBeLessThan(400)
            await expectRendered(page)
        }
    })
})
