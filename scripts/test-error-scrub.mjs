import assert from 'node:assert/strict'

import { buildReport, mask, reportKey, withoutQuery } from '../resources/js/error-scrub.js'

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

test('a URL perde a query string e o fragmento', () => {
    assert.equal(withoutQuery('https://x.com/painel/clientes?search=Juliana#topo'), 'https://x.com/painel/clientes')
    assert.equal(withoutQuery(''), null)
    assert.equal(withoutQuery(undefined), null)
})

test('e-mail, telefone e número longo somem do texto', () => {
    const text = mask('Falha ao avisar juliana@exemplo.com no (67) 99999-0001, no 6799990002 e no 123456789012')

    assert.ok(!text.includes('juliana'))
    assert.ok(!text.includes('99999'))
    assert.ok(!text.includes('6799990002'))
    assert.ok(!text.includes('123456789012'))
    assert.ok(text.includes('[e-mail]'))
    assert.ok(text.includes('[telefone]'))
})

test('o relatório do erro vem limpo, com a origem tirada do stack', () => {
    const error = new TypeError('Cannot read properties of null (juliana@exemplo.com)')
    error.stack = [
        'TypeError: Cannot read properties of null (juliana@exemplo.com)',
        '    at setup (https://barbearia.marcaionline.com.br/build/assets/app-abc123.js?v=67999990001:12:345)',
        '    at render (https://barbearia.marcaionline.com.br/build/assets/vue.js:1:2)',
    ].join('\n')

    const report = buildReport(error, { url: 'https://barbearia.marcaionline.com.br/agendar?nome=Juliana&telefone=67999990001' })

    assert.equal(report.name, 'TypeError')
    assert.equal(report.url, 'https://barbearia.marcaionline.com.br/agendar')
    assert.equal(report.file, 'https://barbearia.marcaionline.com.br/build/assets/app-abc123.js')
    assert.equal(report.line, 12)
    assert.ok(!report.message.includes('juliana'))
    assert.ok(!report.stack.includes('juliana'))
    assert.ok(!report.stack.includes('67999990001'))
    assert.ok(!report.stack.includes('?v='))
})

test('rejeição com objeto não vaza o conteúdo do objeto', () => {
    const report = buildReport({ customer_name: 'Juliana Alves', customer_phone: '(67) 99999-0001' }, { name: 'UnhandledRejection' })

    assert.equal(report.name, 'UnhandledRejection')
    assert.equal(report.message, '[object Object]')
    assert.ok(!JSON.stringify(report).includes('Juliana'))
})

test('texto solto vira mensagem limpa, com a origem do evento', () => {
    const report = buildReport('Falhou para 67999990001', { file: 'https://x.com/build/app.js?id=1', line: 9 })

    assert.equal(report.message, 'Falhou para [telefone]')
    assert.equal(report.file, 'https://x.com/build/app.js')
    assert.equal(report.line, 9)
})

test('a chave de repetição ignora a URL', () => {
    const a = buildReport(new Error('x'), { url: 'https://x.com/a' })
    const b = buildReport(new Error('x'), { url: 'https://x.com/b' })

    a.stack = b.stack = null
    assert.equal(reportKey({ ...a, file: 'f', line: 1 }), reportKey({ ...b, file: 'f', line: 1 }))
})

test('texto grande é cortado no limite', () => {
    const report = buildReport(new Error('a'.repeat(5000)))

    assert.equal(report.message.length, 2000)
})

if (failures > 0) {
    console.error(`\n${failures} teste(s) falharam`)
    process.exit(1)
}

console.log('\nlimpeza dos erros do navegador ok')
