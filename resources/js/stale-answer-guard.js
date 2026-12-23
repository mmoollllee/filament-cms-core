/**
 * A late answer to a parallel Livewire call leaves the page as it is by then.
 *
 * Filament asks for some things in parallel to the page's other calls (`async: true`): the
 * files of an upload field as it appears, the options of a select, the addresses of a rich
 * editor's pictures. The answer also carries the page's state from when the call left, and
 * Livewire takes that over without asking whether something newer arrived since. That is how,
 * on a slow connection, the upload fields of the page header undid a block's options: the
 * dialog that had opened meanwhile stayed on screen, but the server no longer knew it was
 * open, and submitting it closed it without saving or saying so. Where the call had taken
 * something typed along, Filament even answers with the page's HTML, and the dialog vanished.
 * A block deleted meanwhile was still there after saving, and what had been saved meanwhile
 * was written back by the next save, or kept that save from going through.
 *
 * An answer that was overtaken therefore brings the page's current state instead of its own,
 * and no HTML; what the call asked for still arrives. Any other answer stays as it is.
 * Registered once, whether Livewire has started already or not, and not again when
 * wire:navigate runs the page's scripts anew.
 *
 * A workaround for Livewire, 4.4.13 included: https://github.com/livewire/livewire/pull/10925
 * (for the upload field: https://github.com/filamentphp/filament/issues/21173). It can go once
 * tests/Browser/PanelStaleAnswerTest.php of filament-cms passes without it; that pull request
 * as of 2026-12-15 leaves out a call sent while the newer one was already under way.
 */
;(() => {
    if (window.filamentCmsStaleAnswerGuard) {
        return
    }

    window.filamentCmsStaleAnswerGuard = true

    const guard = () =>
        window.Livewire.interceptRequest(({ request, onSuccess }) => {
            const parallel = [...request.messages]
                .filter((message) => message.isAsync())
                .map((message) => ({ message, sentState: message.component.snapshotEncoded }))

            // Livewire goes on with the very object it hands in here.
            onSuccess(({ json }) =>
                parallel.forEach(({ message, sentState }) => {
                    const { id, snapshotEncoded: currentState } = message.component

                    if (currentState === sentState) {
                        return
                    }

                    const answer = json.components.find(({ snapshot }) => snapshot && JSON.parse(snapshot).memo.id === id)

                    if (answer) {
                        answer.snapshot = currentState
                        // The page as the older state renders it; `partials` are Filament's.
                        delete answer.effects.html
                        delete answer.effects.partials
                        // What was typed before the call left may be missing there: it stays,
                        // and goes out with the next call.
                        message.updates = {}
                    }
                }),
            )
        })

    if (window.Livewire) {
        guard()
    } else {
        document.addEventListener('livewire:init', guard, { once: true })
    }
})()
