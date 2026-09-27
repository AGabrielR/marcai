import assert from 'node:assert/strict'

import { DATA_COLLECTION, mask, scrubBreadcrumb, scrubEvent, withoutQuery } from '../resources/js/sentry-scrub.js'

let failures = 0

function test(name, fn) {
    try {
        fn()
        console.log(`ok   ${name}`)
    } catch (error) {
        failures++
        console.error(`FAIL ${name}\n     ${error.message}`)
    }
}

test('nenhuma categoria de dado pessoal fica ligada', () => {
    assert.equal(DATA_COLLECTION.userInfo, false)
    assert.equal(DATA_COLLECTION.cookies, false)
    assert.equal(DATA_COLLECTION.httpHeaders, false)
    assert.deepEqual(DATA_COLLECTION.httpBodies, [])
    assert.equal(DATA_COLLECTION.urlQueryParams, false)
    assert.equal(DATA_COLLECTION.stackFrameVariables, false)
})

test('a URL perde a query string e o fragmento', () => {
    assert.equal(withoutQuery('https://x.com/painel/clientes?search=Juliana#topo'), 'https://x.com/painel/clientes')
})

test('e-mail e telefone somem do texto', () => {
    const text = mask('Falha ao avisar juliana@exemplo.com no (67) 99999-0001 e no 6799990002')

    assert.ok(!text.includes('juliana'))
    assert.ok(!text.includes('99999'))
    assert.ok(!text.includes('6799990002'))
})

test('breadcrumb de console é descartado', () => {
    assert.equal(scrubBreadcrumb({ category: 'console', message: 'payload com Juliana' }), null)
})

test('breadcrumb de requisição perde a query', () => {
    const crumb = scrubBreadcrumb({ category: 'fetch', data: { url: '/painel/clientes?search=67999990001', method: 'GET' } })

    assert.equal(crumb.data.url, '/painel/clientes')
    assert.equal(crumb.data.method, 'GET')
})

test('o evento fica só com a URL, a mensagem limpa e o id do usuário', () => {
    const event = scrubEvent({
        request: { url: 'https://x.com/agendar?nome=Juliana', headers: { Referer: 'https://x.com/?telefone=67999990001' } },
        exception: { values: [{ value: 'Cannot read properties of null (juliana@exemplo.com)' }] },
        user: { id: 7, email: 'dono@exemplo.com', ip_address: '10.0.0.1' },
        breadcrumbs: [{ category: 'console', message: 'Juliana' }, { category: 'navigation', data: { to: '/painel?x=1' } }],
    })

    assert.deepEqual(event.request, { url: 'https://x.com/agendar' })
    assert.ok(!event.exception.values[0].value.includes('juliana'))
    assert.deepEqual(event.user, { id: 7 })
    assert.equal(event.breadcrumbs.length, 1)
    assert.equal(event.breadcrumbs[0].data.to, '/painel')
})

test('evento sem usuário continua sem usuário', () => {
    assert.equal(scrubEvent({ message: 'x' }).user, undefined)
})

if (failures > 0) {
    console.error(`\n${failures} teste(s) falharam`)
    process.exit(1)
}

console.log('\nlimpeza do Sentry ok')
