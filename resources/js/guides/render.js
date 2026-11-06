export const HELP_SECTIONS = {
    '/painel/dashboard': 'agenda-do-dia',
    '/painel/agendamentos': 'pelo-painel',
    '/painel/pedidos': 'pelo-painel',
    '/painel/servicos': 'catalogo',
    '/painel/profissionais': { s: 'profissionais', p: 'equipe' },
    '/painel/locais': 'configuracoes',
    '/painel/clientes': 'clientes',
    '/painel/clube': 'assinaturas',
    '/painel/promocoes': 'promocoes',
    '/painel/cobrancas': 'a-receber-e-relatorios',
    '/painel/relatorios': 'a-receber-e-relatorios',
    '/painel/avaliacoes': 'confirmacao-e-avaliacao',
    '/painel/equipe': 'equipe',
    '/painel/comunicados': 'equipe',
    '/painel/historico': 'equipe',
    '/painel/minha-conta': 'equipe',
    '/painel/bloqueios': 'ferias-e-bloqueios',
    '/painel/orcamentos': { s: 'orcamento', p: 'catalogo' },
    '/painel/configuracoes': 'configuracoes',
    '/painel/divulgar': 'primeiros-passos',
    '/painel/assistente': 'marcai-ia',
}

export function pick(value, mode) {
    if (value && typeof value === 'object' && !Array.isArray(value) && ('s' in value || 'p' in value)) {
        return value[mode] ?? value.s ?? value.p
    }

    return value
}

export function rich(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/\[([^\]]+)\]\((#[a-z0-9-]+|\/[^\s)]*)\)/g, '<a href="$2">$1</a>')
}

export function visibleGroups(guide, mode) {
    const shows = (item) => !mode || !item.modes || item.modes.includes(mode)

    return guide.groups
        .filter(shows)
        .map((group) => ({ ...group, sections: group.sections.filter(shows) }))
        .filter((group) => group.sections.length)
}

function blockTexts(block, mode) {
    const texts = []
    const add = (value) => {
        const picked = pick(value, mode)

        if (Array.isArray(picked)) {
            picked.forEach(add)
        } else if (picked && typeof picked === 'object') {
            Object.values(picked).forEach(add)
        } else if (picked !== undefined && picked !== null) {
            texts.push(String(picked))
        }
    }

    for (const key of ['p', 'h', 'tip', 'quote', 'list', 'caption']) {
        if (key in block) {
            add(block[key])
        }
    }

    for (const step of pick(block.steps, mode) || []) {
        add(step.title)
        add(step.text)
    }

    for (const item of pick(block.gallery, mode) || []) {
        add(item.caption)
    }

    for (const item of pick(block.faq, mode) || []) {
        add(item.q)
        add(item.a)
    }

    if (block.compare) {
        add(block.compare.headers)
        block.compare.rows.forEach(add)
    }

    return texts
}

export function sectionText(section, mode) {
    return [pick(section.title, mode), ...section.blocks.flatMap((block) => blockTexts(block, mode))].join(' ')
}

export function searchText(guide, mode) {
    return visibleGroups(guide, mode).flatMap((group) => group.sections.map((section) => sectionText(section, mode))).join(' ')
}

export function imagePath(name) {
    return name.includes('/') ? name : `guia/${name}`
}

export function imagePaths(guide, mode) {
    return visibleGroups(guide, mode).flatMap((group) => group.sections.flatMap((section) => section.blocks.flatMap((block) => [
        ...(block.image ? [pick(block.image, mode)] : []),
        ...(pick(block.gallery, mode) || []).map((item) => pick(item.image, mode)),
    ]))).map(imagePath)
}

export function helpSectionFor(path, mode) {
    const clean = String(path || '').split(/[?#]/)[0]
    const prefix = Object.keys(HELP_SECTIONS)
        .filter((key) => clean === key || clean.startsWith(`${key}/`))
        .sort((a, b) => b.length - a.length)[0]

    return prefix ? pick(HELP_SECTIONS[prefix], mode) : 'o-que-e'
}

export function normalize(text) {
    return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
}
