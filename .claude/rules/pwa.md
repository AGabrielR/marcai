---
paths:
  - "**/*AppManifest*"
  - "public/sw.js"
  - "resources/js/pwa.js"
  - "**/InstallAppButton*"
  - "**/IosInstallGuide*"
  - "resources/views/app.blade.php"
---

## Aplicativo instalável (PWA)

`AppManifestController` serve `/manifest.webmanifest` **por tenant**: nome, cor, descrição e
ícones saem do cliente resolvido pelo `TenantContext`. No domínio central, sai a marca do Marcaí.

`/app-icon-{180,192,512}.png` é gerado com GD e **preenche o quadrado inteiro** (o iPhone e o Android arredondam por conta
própria): logo do cliente quase quadrado (proporção 0,8 a 1,25) cobre tudo, cortado no centro; logo comprido fica com 6% de
margem sobre a **cor da borda do próprio logo** (`edgeColor()`, média dos pixels opacos da borda; transparente cai na cor
primária), para não aparecer moldura de outra cor; o Marcaí (domínio central) é o fundo escuro da marca até a borda; sem
logo, a marca do Marcaí sobre a cor primária. O manifest aponta o `maskable` para `/app-icon-maskable-512.png`, com o
conteúdo dentro da zona segura (16% de margem) na mesma cor de fundo, porque o Android recorta em círculo. `VERSION` entra
na chave do cache: mudou o desenho, suba o número. Quem já instalou só vê o ícone novo depois de remover e instalar de novo. O resultado é gravado em
`storage/app/public/app-icons/`, com o hash de `logo_path + cor + nome` na chave: trocar o logo
gera um arquivo novo, sem precisar limpar cache.

O service worker (`public/sw.js`) é deliberadamente burro: cache só de CSS/JS/fontes e uma página
offline. **Nunca coloque resposta de Inertia em cache** — agenda vencida é pior que tela de erro.

`resources/js/pwa.js` guarda o `beforeinstallprompt`; no iOS, que não tem esse evento, o
`InstallAppButton` abre o `IosInstallGuide.vue`: um iPhone desenhado em HTML que passa sozinho pelos passos (a cada 2,8 s,
parado com `prefers-reduced-motion`), sincronizado com a lista. No Safari do iOS 26 o Compartilhar fica atrás do **•••**, então
são 5 passos (com o aviso de que em iOS antigo se começa pelo 2); Chrome, Firefox e Edge no iPhone têm o Compartilhar ao lado
do endereço (4 passos). Texto com `<b>` dentro de item `flex` vira coluna separada: o guia antigo ficava desalinhado por isso.
O botão aparece também no `AdminLayout`, para o vendedor instalar o painel dele. Registro do worker só acontece em `https:`.
