import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

import { ownerGuide } from '../resources/js/guides/owner.js'
import { sellerGuide } from '../resources/js/guides/seller.js'
import { HELP_SECTIONS, helpSectionFor, imagePaths, pick, rich, searchText, visibleGroups } from '../resources/js/guides/render.js'

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const SIZES = JSON.parse(readFileSync(resolve(ROOT, 'resources/js/guides/image-sizes.json'), 'utf8'))
let failures = 0

function test(name, fn) {
    try {
        fn()
        console.log(`ok   ${name}`)
    } catch (error) {
        failures++
        console.log(`FAIL ${name}\n     ${error.message}`)
    }
}

const modes = [['owner servicos', ownerGuide, 's'], ['owner pedidos', ownerGuide, 'p'], ['seller', sellerGuide, null]]

test('pick escolhe o texto do modo e aceita texto simples', () => {
    assert.equal(pick({ s: 'agenda', p: 'pedidos' }, 's'), 'agenda')
    assert.equal(pick({ s: 'agenda', p: 'pedidos' }, 'p'), 'pedidos')
    assert.equal(pick('igual', 'p'), 'igual')
    assert.deepEqual(pick(['a', 'b'], 's'), ['a', 'b'])
})

test('rich escapa HTML e so aceita negrito e link interno', () => {
    assert.equal(rich('<img src=x onerror=alert(1)>'), '&lt;img src=x onerror=alert(1)&gt;')
    assert.equal(rich('um **destaque** aqui'), 'um <strong>destaque</strong> aqui')
    assert.equal(rich('veja [Assinaturas](#assinaturas)'), 'veja <a href="#assinaturas">Assinaturas</a>')
    assert.equal(rich('[privacidade](/privacidade)'), '<a href="/privacidade">privacidade</a>')
    assert.equal(rich('[fora](https://exemplo.com)'), '[fora](https://exemplo.com)')
    assert.equal(rich('[js](javascript:alert(1))'), '[js](javascript:alert(1))')
})

for (const [name, guide, mode] of modes) {
    test(`${name}: ids de grupo e de secao sao unicos e em formato de link`, () => {
        const ids = visibleGroups(guide, mode).flatMap((group) => [group.id, ...group.sections.map((section) => section.id)])

        assert.equal(new Set(ids).size, ids.length, `repetidos: ${ids.filter((id, index) => ids.indexOf(id) !== index)}`)
        ids.forEach((id) => assert.match(id, /^[a-z0-9-]+$/, id))
    })

    test(`${name}: toda imagem citada existe em resources/images`, () => {
        const missing = imagePaths(guide, mode).filter((path) => !existsSync(resolve(ROOT, 'resources/images', `${path}.webp`)))

        assert.deepEqual(missing, [])
    })

    test(`${name}: toda imagem tem largura e altura gravadas (sem pulo ao carregar)`, () => {
        assert.deepEqual(imagePaths(guide, mode).filter((path) => !SIZES[path]), [], 'rode python3 scripts/guia/imagens.py')
    })

    test(`${name}: todo link interno com # aponta para uma secao visivel`, () => {
        const ids = new Set(visibleGroups(guide, mode).flatMap((group) => group.sections.map((section) => section.id)))
        const anchors = [...searchText(guide, mode).matchAll(/\]\(#([a-z0-9-]+)\)/g)].map((match) => match[1])

        assert.deepEqual(anchors.filter((anchor) => !ids.has(anchor)), [])
    })

    test(`${name}: nenhum texto ficou sem a versao do modo`, () => {
        assert.doesNotMatch(searchText(guide, mode), /\[object Object\]|undefined/)
    })
}

test('o guia de pedidos esconde o que e so de agendamentos', () => {
    const ids = visibleGroups(ownerGuide, 'p').flatMap((group) => group.sections.map((section) => section.id))

    assert.ok(!ids.includes('trocar-horario'))
    assert.ok(!ids.includes('orcamento'))
    assert.ok(visibleGroups(ownerGuide, 's').some((group) => group.sections.some((section) => section.id === 'orcamento')))
})

test('a Ajuda do painel so aponta para secoes que existem nos dois modos em que aparece', () => {
    for (const [prefix, section] of Object.entries(HELP_SECTIONS)) {
        for (const mode of ['s', 'p']) {
            const ids = visibleGroups(ownerGuide, mode).flatMap((group) => group.sections.map((item) => item.id))
            const target = helpSectionFor(prefix, mode)

            assert.ok(ids.includes(target), `${prefix} (${mode}) aponta para ${target}, que nao existe`)
        }

        assert.ok(section)
    }

    assert.equal(helpSectionFor('/painel/agendamentos/novo', 's'), 'pelo-painel')
    assert.equal(helpSectionFor('/painel/clube?aba=membros', 's'), 'assinaturas')
    assert.equal(helpSectionFor('/painel/qualquer-coisa', 's'), 'o-que-e')
    assert.equal(helpSectionFor('/painel/orcamentos', 'p'), 'catalogo')
})

if (failures) {
    console.log(`\nGuias: ${failures} falhou`)
    process.exit(1)
}

console.log('\nGuias: tudo certo')
