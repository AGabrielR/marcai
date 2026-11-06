import sharp from 'sharp'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const SRC = `${ROOT}/docs/screenshots`
const OUT = `${ROOT}/resources/images/vitrine`

const jobs = [
    ['16-servico-de-sempre', 'servico-de-sempre', 780],
    ['25-produto-de-sempre', 'produto-de-sempre', 780],
    ['30-painel-agenda', 'painel-agenda', 1800],
    ['33-painel-relatorios', 'painel-relatorios', 1800],
    ['36-painel-mobile', 'painel-mobile', 780],
    ['47-painel-equipe', 'painel-equipe', 1800],
    ['90-painel-marcai-ia', 'painel-marcai-ia', 1800],
    ['108-orcamento-pedido', 'tatuagem-pedido', 780],
    ['109-orcamento-sinal', 'tatuagem-sinal', 780],
    ['111-orcamento-rascunho', 'tatuagem-rascunho', 780],
    ['110-painel-orcamento-comprovante', 'painel-orcamentos', 1800],
    ['113-domicilio-onde-escuro', 'domicilio-onde-escuro', 780],
    ['114-domicilio-dados-escuro', 'domicilio-dados-escuro', 780],
    ['117-domicilio-confirmado-escuro', 'domicilio-confirmado-escuro', 780],
    ['41-pedidos-lista', 'painel-pedidos', 1800],
    ['45-painel-clientes-escuro', 'painel-clientes-escuro', 1800],
    ['52-painel-cobrancas-escuro', 'painel-cobrancas-escuro', 1800],
    ['53-painel-novo-agendamento-escuro', 'painel-novo-agendamento-escuro', 1800],
    ['76-clube-mensalidades-escuro', 'painel-clube-escuro', 1800],
    ['116-painel-agenda-deslocamento', 'painel-domicilio', 1800],
    ['118-arena-quadra', 'arena-quadra', 780],
    ['119-arena-horario', 'arena-horario', 780],
    ['120-arena-confirmado', 'arena-confirmado', 780],
    ['121-arena-agenda-escuro', 'painel-arena-escuro', 1800],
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
