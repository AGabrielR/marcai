const KEY = 'marcai:contato'

export function loadContact() {
    try {
        const value = JSON.parse(window.localStorage.getItem(KEY) || 'null')

        return value && typeof value === 'object' ? value : null
    } catch {
        return null
    }
}

export function saveContact(contact) {
    try {
        window.localStorage.setItem(KEY, JSON.stringify({
            name: contact.name || '',
            phone: contact.phone || '',
            email: contact.email || '',
        }))
    } catch {
        return
    }
}

export function clearContact() {
    try {
        window.localStorage.removeItem(KEY)
    } catch {
        return
    }
}
