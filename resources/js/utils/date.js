/**
 * Formatage uniforme des dates côté front (français).
 *
 * - formatDateFr('2026-12-03')          => 03/12/2026
 * - formatDateTimeFr('2026-12-03 11:59') => 03/12/2026 à 11h59
 */
export function parseDateFr(value) {
    if (!value) return null

    if (value instanceof Date) {
        return isNaN(value.getTime()) ? null : value
    }

    const raw = String(value)

    // Une date pure "YYYY-MM-DD" est interprétée en heure locale (pas UTC).
    const dateOnly = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/)
    if (dateOnly) {
        return new Date(
            Number(dateOnly[1]),
            Number(dateOnly[2]) - 1,
            Number(dateOnly[3]),
        )
    }

    const parsed = new Date(raw)
    return isNaN(parsed.getTime()) ? null : parsed
}

const pad = (n) => String(n).padStart(2, '0')

export function formatDateFr(value, fallback = '-') {
    const date = parseDateFr(value)
    if (!date) return fallback

    return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`
}

export function formatDateTimeFr(value, fallback = '-') {
    const date = parseDateFr(value)
    if (!date) return fallback

    return `${formatDateFr(date)} à ${pad(date.getHours())}h${pad(date.getMinutes())}`
}
