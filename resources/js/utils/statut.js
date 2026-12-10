/**
 * Marqueurs visuels des statuts (membres & utilisateurs).
 *
 * Chaque code de statut reçoit une couleur et un point de couleur afin que
 * les statuts "sensibles" (suspendu, radié, bloqué...) ressortent clairement
 * dans les listes.
 */
const STATUS_MAP = {
    actif: { badge: 'bg-emerald-50 text-emerald-700 border-emerald-200', dot: 'bg-emerald-500' },
    desactive: { badge: 'bg-gray-100 text-gray-600 border-gray-200', dot: 'bg-gray-400' },
    inactif: { badge: 'bg-gray-100 text-gray-600 border-gray-200', dot: 'bg-gray-400' },
    suspendu: { badge: 'bg-amber-50 text-amber-700 border-amber-200', dot: 'bg-amber-500' },
    suspendue: { badge: 'bg-amber-50 text-amber-700 border-amber-200', dot: 'bg-amber-500' },
    radie: { badge: 'bg-rose-50 text-rose-700 border-rose-200', dot: 'bg-rose-500' },
    bloque: { badge: 'bg-red-50 text-red-700 border-red-200', dot: 'bg-red-500' },
    'en attente': { badge: 'bg-blue-50 text-blue-700 border-blue-200', dot: 'bg-blue-500' },
}

const DEFAULT_STYLE = {
    badge: 'bg-slate-100 text-slate-700 border-slate-200',
    dot: 'bg-slate-400',
}

export function normalizeStatut(code) {
    return String(code ?? '')
        .toLowerCase()
        .replace(/_/g, ' ')
        .trim()
}

export function statutStyle(code) {
    return STATUS_MAP[normalizeStatut(code)] || DEFAULT_STYLE
}

export function statutLabel(code, fallback = '') {
    if (fallback) return fallback

    const normalized = normalizeStatut(code)
    if (!normalized) return '—'

    return normalized.charAt(0).toUpperCase() + normalized.slice(1)
}
