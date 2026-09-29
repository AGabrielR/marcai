import sharp from 'sharp'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const SRC = `${ROOT}/docs/screenshots`
const OUT = `${ROOT}/resources/images/vitrine`

const jobs = [
    ['12-servico-catalogo', 'wizard-1-servico', 780],
    ['13-servico-calendario', 'wizard-2-data', 780],
    ['14-servico-horarios', 'wizard-3-horario', 780],
    ['15-servico-dados', 'wizard-4-dados', 780],
    ['16-servico-de-sempre', 'servico-de-sempre', 780],
    ['20-produto-catalogo', 'produto-1-catalogo', 780],
    ['21-produto-carrinho', 'produto-2-carrinho', 780],
    ['24-produto-resumo', 'produto-3-resumo', 780],
    ['25-produto-de-sempre', 'produto-de-sempre', 780],
    ['30-painel-agenda', 'painel-agenda', 1800],
    ['33-painel-relatorios', 'painel-relatorios', 1800],
    ['36-painel-mobile', 'painel-mobile', 780],
    ['41-pedidos-lista', 'painel-pedidos', 1800],
    ['45-painel-clientes', 'painel-clientes', 1800],
    ['46-painel-cliente', 'painel-cliente', 1800],
    ['47-painel-equipe', 'painel-equipe', 1800],
    ['48-painel-comunicados', 'painel-comunicados', 1800],
    ['52-painel-cobrancas', 'painel-cobrancas', 1800],
    ['53-painel-novo-agendamento', 'painel-novo-agendamento', 1800],
    ['76-clube-mensalidades', 'painel-clube', 1800],
    ['78-painel-promocoes', 'painel-promocoes', 1800],
]

let total = 0

for (const [src, out, width] of jobs) {
    const info = await sharp(`${SRC}/${src}.png`)
        .resize({ width, withoutEnlargement: true })
        .webp({ quality: 82, effort: 6 })
        .toFile(`${OUT}/${out}.webp`)

    total += info.size
    console.log(`${out}.webp  ${(info.size / 1024).toFixed(0)} KB  ${info.width}x${info.height}`)
}

console.log(`TOTAL: ${(total / 1024).toFixed(0)} KB`)
