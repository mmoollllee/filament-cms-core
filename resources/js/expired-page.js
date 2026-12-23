/**
 * An expired page asks in German whether to load it anew.
 *
 * The server refuses a page's calls (419) once the session is gone, or once a deploy has
 * changed what Livewire takes from a page. Livewire then asks in English. The rest stays as
 * Livewire does it: it asks once, however many calls are refused, and whoever declines stays
 * on the page with everything typed there, while the page stops polling.
 *
 * That the page has expired is kept on `window`: an app may ask the same on its public pages
 * with a script of its own, and a page that has both asks once as well.
 */
;(() => {
    const askWhetherToReload = () => {
        window.Livewire.interceptRequest(({ onError }) => {
            onError(({ response, preventDefault }) => {
                if (response.status !== 419) {
                    return
                }

                preventDefault()

                if (window.pageHasExpired) {
                    return
                }

                window.pageHasExpired = true

                if (window.confirm('Ihre Sitzung ist abgelaufen.\nMöchten Sie die Seite neu laden?')) {
                    window.location.reload()
                }
            })
        })

        // Livewire pauses its polls when it asks itself; with preventDefault() it never learns of the expiry.
        window.Livewire.interceptAction(({ action }) => {
            if (window.pageHasExpired && action.metadata.type === 'poll') {
                action.cancel()
            }
        })
    }

    if (window.Livewire) {
        askWhetherToReload()
    } else {
        document.addEventListener('livewire:init', askWhetherToReload, { once: true })
    }
})()
