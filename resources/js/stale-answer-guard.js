/**
 * The answer to a parallel call undoes nothing on the page.
 *
 * Filament fetches some things in parallel to the page's other calls (`async: true`): the
 * files of an upload field as it appears, the options of a select, the addresses of a rich
 * editor's pictures, values that load later. On a slow connection, that undid what happened
 * on the page meanwhile:
 *
 * - The answer also carries the page's state from when the call left, and Livewire takes that
 *   over without asking whether something newer arrived since. That is how the upload fields
 *   of the page header undid a block's options: the dialog that had opened meanwhile stayed
 *   on screen, but the server no longer knew it was open, and submitting it closed it without
 *   saving or saying so. Where the call had taken something typed along, Filament even answers
 *   with the page's HTML, and the dialog vanished. A block deleted meanwhile was still there
 *   after saving, and what had been saved meanwhile was written back by the next save, or kept
 *   that save from going through.
 * - If it arrives before the answer to an older call, that older answer puts back what had
 *   been typed in between.
 * - While such a call is the oldest one under way, Livewire no longer has the page's other
 *   calls wait for each other. A dialog opened right after the title was left closed again
 *   with the answer to the title.
 *
 * So if the page had another call out meanwhile, the state and the HTML of such an answer are
 * left out: what was asked for arrives, and what was typed before the call left goes out once
 * more with the next one. Otherwise Livewire takes the answer over as usual. Leaving them out
 * every time would have the server handle twice what was typed: on a page that saves each
 * change by itself, a picture put into a text was stored a second time. And Livewire's queue
 * does not get to see these calls.
 *
 * Having them wait their turn (without `async`) looks simpler and loses data. Livewire sends
 * what waits together in one message, and for a table's select column Filament renders nothing
 * then: somebody just assigned vanished from the cell, and with the next pick there from the
 * record as well.
 *
 * Registered once, whether Livewire has started already or not, and not again when
 * wire:navigate runs the page's scripts anew.
 *
 * A workaround for Livewire, 4.4.13 included: https://github.com/livewire/livewire/pull/10925
 * (for the upload field: https://github.com/filamentphp/filament/issues/21173). It can go once
 * tests/Browser/PanelStaleAnswerTest.php of filament-cms passes without it, all but the last
 * test; that pull request as of 2026-12-15 covers the first point only, and not a call sent
 * while the newer one was already under way.
 */
;(() => {
    if (window.filamentCmsStaleAnswerGuard) {
        return
    }

    window.filamentCmsStaleAnswerGuard = true

    const guard = () => {
        const underWay = new Set()

        window.Livewire.interceptMessage(({ message, onFinish }) => {
            underWay.add(message)
            onFinish(() => underWay.delete(message))
        })

        window.Livewire.interceptRequest(({ request, onSuccess }) => {
            const parallel = [...request.messages]
                .map((message, index) => ({ message, index, sentState: message.component.snapshotEncoded }))
                .filter(({ message }) => message.isAsync())

            // The queue goes by this: no other call has the same.
            parallel.forEach(({ message }) => (message.scope = Symbol()))

            onSuccess(({ json }) =>
                parallel.forEach(({ message, index, sentState }) => {
                    const { component } = message
                    // The server answers in the order of the messages, and Livewire goes on with this very object.
                    const answer = json.components[index]
                    // What shares the request is answered along with it.
                    const isAlone = [...underWay].every(
                        (other) => other.isAsync() || other.component !== component || request.messages.has(other),
                    )

                    if (!answer.snapshot || (component.snapshotEncoded === sentState && isAlone)) {
                        return
                    }

                    answer.snapshot = component.snapshotEncoded
                    // The page as the older state renders it; `partials` are Filament's.
                    delete answer.effects.html
                    delete answer.effects.partials
                    // What was typed counts as not sent yet.
                    message.updates = {}
                }),
            )
        })
    }

    if (window.Livewire) {
        guard()
    } else {
        document.addEventListener('livewire:init', guard, { once: true })
    }
})()
