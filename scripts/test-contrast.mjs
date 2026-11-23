import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

import {
    MIN_RATIO,
    TEXT_RATIO,
    contrastRatio,
    readableInk,
    readableInkDark,
    readableOn,
} from '../resources/js/contrast.js'

const cases = []

function test(name, fn) {
    try {
        fn()
        cases.push(['ok', name])
    } catch (error) {
        cases.push(['falhou', name, error.message])
    }
}

test('cor clara do cliente recebe texto escuro', () => {
    assert.equal(readableOn('#f2d8b5'), '#18181b')
})

test('cor escura do cliente recebe texto branco', () => {
    assert.equal(readableOn('#0e192c'), '#ffffff')
})

test('o teal do produto continua com texto branco', () => {
    assert.equal(readableOn('#0D9488'), '#ffffff')
})

test('o rosa dos presets continua com texto branco', () => {
    assert.equal(readableOn('#EC4899'), '#ffffff')
})

test('amarelo e verde claros recebem texto escuro', () => {
    assert.equal(readableOn('#F59E0B'), '#18181b')
    assert.equal(readableOn('#22C55E'), '#18181b')
})

test('todo preset do seletor fica acima do minimo legivel', () => {
    const presets = [
        '#0D9488', '#0EA5E9', '#6366F1', '#8B5CF6', '#EC4899',
        '#F43F5E', '#EA580C', '#F59E0B', '#22C55E', '#52525B',
    ]

    for (const color of presets) {
        const ratio = contrastRatio(color, readableOn(color))
        assert.ok(ratio >= MIN_RATIO, `${color} ficou em ${ratio.toFixed(2)}`)
    }
})

test('a tinta clara sempre alcanca 4.5:1 sobre branco', () => {
    const colors = ['#f2d8b5', '#ffffff', '#F59E0B', '#22C55E', '#0D9488', '#0e192c']

    for (const color of colors) {
        const ratio = contrastRatio(readableInk(color), '#ffffff')
        assert.ok(ratio >= TEXT_RATIO, `${color} ficou em ${ratio.toFixed(2)}`)
    }
})

test('a tinta escura sempre alcanca 4.5:1 sobre o fundo escuro', () => {
    const colors = ['#0e192c', '#000000', '#0D9488', '#f2d8b5', '#52525B']

    for (const color of colors) {
        const ratio = contrastRatio(readableInkDark(color), '#18181b')
        assert.ok(ratio >= TEXT_RATIO, `${color} ficou em ${ratio.toFixed(2)}`)
    }
})

test('cor invalida nao derruba o calculo', () => {
    assert.equal(typeof readableOn('sem-cor'), 'string')
    assert.equal(typeof readableOn(''), 'string')
    assert.equal(typeof readableOn(null), 'string')
    assert.equal(typeof readableInk(undefined), 'string')
})

test('notacao curta de tres digitos e aceita', () => {
    assert.equal(readableOn('#fff'), readableOn('#ffffff'))
    assert.equal(readableOn('#000'), readableOn('#000000'))
})

test('secundaria clara e escura produzem textos opostos', () => {
    assert.equal(readableOn('#f2d8b5'), '#18181b')
    assert.equal(readableOn('#0e192c'), '#ffffff')
    assert.notEqual(readableOn('#f2d8b5'), readableOn('#0e192c'))
})

test('o botao teal fixo do admin, da landing e do login passa de 4.5:1 com texto branco, parado e no hover', () => {
    const css = readFileSync(new URL('../resources/css/app.css', import.meta.url), 'utf8')
    const block = css.match(/@utility teal-solid \{([\s\S]*?)\n\}/)?.[1] ?? ''
    const colors = [...block.matchAll(/background-color:\s*(#[0-9a-f]{6})/gi)].map((match) => match[1])

    assert.equal(colors.length, 2, 'teal-solid precisa de uma cor parada e uma de hover')

    for (const color of colors) {
        const ratio = contrastRatio(color, '#ffffff')
        assert.ok(ratio >= TEXT_RATIO, `${color} ficou em ${ratio.toFixed(2)}`)
    }
})

const failed = cases.filter(([status]) => status === 'falhou')

for (const [status, name, message] of cases) {
    console.log(status === 'ok' ? `  ✓ ${name}` : `  ⨯ ${name}\n    ${message}`)
}

console.log(`\n  Contraste: ${cases.length - failed.length} passou, ${failed.length} falhou`)

process.exit(failed.length ? 1 : 0)
