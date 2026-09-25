// Converte as capturas de docs/screenshots para as imagens WebP da landing.
//
// Roda avulso, porque o sharp NAO e dependencia do projeto: instalar um modulo nativo
// so para gerar imagem deixaria o estagio de assets do build de producao mais pesado
// sem nenhum ganho em tempo de execucao. As .webp ficam versionadas em
// resources/images/vitrine e o Vite as emite com hash.
//
//   docker compose run --rm node sh -c "npm install sharp --no-save --silent; node scripts/gerar-webp.mjs"
//
// Depois de rodar, confira se algum nome mudou em Pages/Central/Welcome.vue.

import sharp from 'sharp'
import { readdir } from 'node:fs/promises'

const SRC = '/var/www/html/docs/screenshots'
const OUT = '/var/www/html/resources/images/vitrine'

const jobs = [
    ['12-servico-catalogo', 'wizard-1-servico', 780],
    ['13-servico-calendario', 'wizard-2-data', 780],
    ['14-servico-horarios', 'wizard-3-horario', 780],
    ['15-servico-dados', 'wizard-4-dados', 780],
    ['20-produto-catalogo', 'produto-1-catalogo', 780],
    ['21-produto-carrinho', 'produto-2-carrinho', 780],
    ['24-produto-resumo', 'produto-3-resumo', 780],
    ['30-painel-agenda', 'painel-agenda', 1800],
    ['33-painel-relatorios', 'painel-relatorios', 1800],
    ['41-pedidos-lista', 'painel-pedidos', 1800],
    ['36-painel-mobile', 'painel-mobile', 780],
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
