import { reactive } from 'vue'

/**
 * État global de confirmation partagé entre toutes les pages et layouts
 * (gestionnaire, administrateur plateforme, super administrateur).
 * Permet d'afficher une vraie modale applicative au lieu de window.confirm(),
 * qui peut être bloqué par le navigateur.
 */
export const confirmDialogState = reactive({
    show: false,
    title: 'Confirmation requise',
    message: 'Êtes-vous sûr de vouloir effectuer cette action ?',
    confirmText: 'Confirmer',
    cancelText: 'Annuler',
    isDanger: false,
    onConfirm: null,
    onCancel: null,
})

export function askConfirm(options = {}) {
    confirmDialogState.title = options.title || 'Confirmation requise'
    confirmDialogState.message = options.message || 'Êtes-vous sûr de vouloir effectuer cette action ?'
    confirmDialogState.confirmText = options.confirmText || 'Confirmer'
    confirmDialogState.cancelText = options.cancelText || 'Annuler'
    confirmDialogState.isDanger = !!options.isDanger
    confirmDialogState.onConfirm = typeof options.action === 'function'
        ? options.action
        : (typeof options.onConfirm === 'function' ? options.onConfirm : null)
    confirmDialogState.onCancel = typeof options.onCancel === 'function' ? options.onCancel : null
    confirmDialogState.show = true
}

export function resolveConfirm(confirmed) {
    confirmDialogState.show = false
    const callback = confirmed ? confirmDialogState.onConfirm : confirmDialogState.onCancel
    confirmDialogState.onConfirm = null
    confirmDialogState.onCancel = null
    if (callback) {
        callback()
    }
}

/**
 * État global des messages de retour (succès, erreur, information, avertissement)
 * et des erreurs HTTP (403, 404, ...) renvoyées par Inertia.
 */
export const alertDialogState = reactive({
    show: false,
    title: 'Information',
    message: '',
    variant: 'info',
})

const DEFAULT_TITLES = {
    success: 'Action confirmée',
    error: 'Action non réalisée',
    warning: 'Attention requise',
    info: 'Information',
}

export function showAlert(options = {}) {
    const variant = ['success', 'error', 'warning', 'info'].includes(options.variant)
        ? options.variant
        : 'info'
    const message = options.message == null ? '' : String(options.message)
    if (!message.trim()) {
        return
    }
    alertDialogState.variant = variant
    alertDialogState.title = options.title || DEFAULT_TITLES[variant]
    alertDialogState.message = message
    alertDialogState.show = true
}

export function closeAlert() {
    alertDialogState.show = false
}

/**
 * Une soumission useForm réussit côté Inertia même lorsque le contrôleur
 * renvoie flash.error ou des erreurs de validation. Fermer la modale uniquement
 * quand aucune erreur n'est présente.
 */
export function hasSuccessfulResponse(page) {
    const props = page?.props
    if (!props) {
        return true
    }
    if (props.flash?.error) {
        return false
    }
    return Object.keys(props.errors || {}).length === 0
}

export function statusTitle(status) {
    if (status === 403) {
        return 'Accès refusé'
    }
    if (status === 404) {
        return 'Élément introuvable'
    }
    if (status === 419) {
        return 'Session expirée'
    }
    if (status === 422) {
        return 'Données invalides'
    }
    if (status >= 500) {
        return 'Erreur du serveur'
    }
    return 'Erreur de traitement'
}

function extractMessageFromHtml(html) {
    if (typeof html !== 'string') {
        return ''
    }
    const doc = new DOMParser().parseFromString(html, 'text/html')
    return (doc.querySelector('.message')?.textContent
        || doc.querySelector('h2')?.textContent
        || doc.querySelector('title')?.textContent
        || '').trim()
}

export function errorMessageForResponse(response) {
    const status = response?.status || 500
    const data = response?.data

    if (typeof data === 'string') {
        const extracted = extractMessageFromHtml(data)
        if (extracted) {
            return extracted
        }
    } else if (data && typeof data === 'object') {
        const errors = data.errors || data.props?.errors
        if (errors && typeof errors === 'object') {
            const messages = Object.values(errors).flat().filter(Boolean).map(String)
            if (messages.length > 0) {
                return messages.slice(0, 5).join('\n')
            }
        }
        if (data.message) {
            return String(data.message)
        }
    }

    const statusMessages = {
        403: "Vous n'avez pas la permission d'effectuer cette action.",
        404: "La ressource demandée n'existe plus ou est introuvable.",
        419: 'Votre session a expiré. Rechargez la page puis réessayez.',
        422: 'Certaines informations saisies sont invalides.',
        500: 'Une erreur inattendue est survenue. Veuillez réessayer.',
    }

    return statusMessages[status] || "L'action n'a pas pu être effectuée. Veuillez réessayer."
}
