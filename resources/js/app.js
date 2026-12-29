import { createApp, h } from 'vue'
import { createInertiaApp, router } from '@inertiajs/vue3'
import GlobalConfirmDialog from '@/Components/GlobalConfirmDialog.vue'
import GlobalAlertDialog from '@/Components/GlobalAlertDialog.vue'
import {
    showAlert,
    statusTitle,
    errorMessageForResponse,
} from '@/utils/confirm'

/**
 * Feedback applicatif unique (confirmations + messages de retour + erreurs HTTP)
 * monté à la racine de l'application, quel que soit le layout utilisé.
 */
function FeedbackRoot({ App, props }) {
    return h('div', [
        h(App, props),
        h(GlobalConfirmDialog),
        h(GlobalAlertDialog),
    ])
}

/**
 * Enregistre une seule fois les listeners Inertia pour éviter les modales
 * dupliquées lors des navigations ou des remontages de composants.
 */
function bindGlobalFeedback() {
    if (window.__tontineFeedbackBound) {
        return
    }
    window.__tontineFeedbackBound = true

    router.on('success', (event) => {
        const props = event.detail?.page?.props || {}
        const flash = props.flash || {}
        if (flash.error) {
            showAlert({ variant: 'error', message: flash.error })
            return
        }
        if (flash.warning) {
            showAlert({ variant: 'warning', message: flash.warning })
            return
        }
        // Ne pas ouvrir un second modal « OK » après une action réussie ou informative
        // (les bandeaux de feedback inline affichent déjà le message si besoin).
        if (flash.success || flash.info) {
            return
        }
        const errors = props.errors || {}
        const messages = Object.values(errors).flat().filter(Boolean).map(String)
        if (messages.length > 0) {
            showAlert({ variant: 'error', title: statusTitle(422), message: messages.slice(0, 5).join('\n') })
        }
    })

    // Inertia déclenche « error » (et non « success ») pour les erreurs de
    // validation Laravel (302 avec sac d'erreurs, ex. refus OCR).
    router.on('error', (event) => {
        const errors = event.detail?.errors || {}
        const messages = Object.values(errors).flat().filter(Boolean).map(String)
        if (messages.length > 0) {
            showAlert({
                variant: 'error',
                title: statusTitle(422),
                message: messages.slice(0, 6).join('\n'),
            })
        }
    })

    router.on('httpException', (event) => {
        const response = event.detail?.response
        showAlert({
            variant: 'error',
            title: statusTitle(response?.status),
            message: errorMessageForResponse(response),
        })
        return false
    })

    router.on('networkError', (event) => {
        showAlert({
            variant: 'error',
            title: 'Connexion impossible',
            message: event.detail?.error?.message
                || 'Impossible de joindre le serveur. Vérifiez votre connexion puis réessayez.',
        })
        return false
    })
}

bindGlobalFeedback()

createInertiaApp({
    resolve: name => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true })
        return pages[`./Pages/${name}.vue`]
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(FeedbackRoot, { App, props }) })
            .use(plugin)
            .mount(el)
    },
})
