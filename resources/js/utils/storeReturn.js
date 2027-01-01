// Only allow a Store destination. The catalogue supplies prices and available items.
export function storeReturn(selection) {
    if (typeof selection !== 'string' || !/^\d+\.\d+(?:\.\d+-\d+)+$/.test(selection)) return null
    return { name: 'package', params: { id: selection.split('.')[0] }, query: { selection } }
}

const checkoutKey = 'store-access-request'

export function rememberStoreRequest(selection, total) {
    sessionStorage.setItem(checkoutKey, JSON.stringify({ selection, total, authenticated: false }))
}

function pendingRequest(selection) {
    try {
        const pending = JSON.parse(sessionStorage.getItem(checkoutKey))
        return pending?.selection === selection ? pending : null
    } catch {
        return null
    }
}

export function completeStoreSignIn(selection) {
    const pending = pendingRequest(selection)
    if (pending) sessionStorage.setItem(checkoutKey, JSON.stringify({ ...pending, authenticated: true }))
    return storeReturn(selection)
}

export function consumeStoreRequest(selection) {
    const pending = pendingRequest(selection)
    if (!pending?.authenticated) return null
    sessionStorage.removeItem(checkoutKey)
    return pending
}
