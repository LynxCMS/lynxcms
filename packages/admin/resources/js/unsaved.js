/**
 * Alpine component for an edit screen's root: shows a bar with Discard and the screen's own save
 * button while the form has unsaved changes, and asks before the screen is left with
 * changes (closing the tab, reloading, or wire:navigate inside the admin). Issue #294.
 *
 * Usage: x-data="lynxUnsaved({ save: ['name', 'label'] })", with <x-lynx-admin::unsaved-bar />
 * inside the root. The argument maps each save method to the properties it saves; a successful
 * call to one makes its properties' current values the new starting point. The second argument
 * compares a property with a server property instead, as the page editor's values with original,
 * which the server moves on after each save: { values: 'original' }.
 *
 * Unsaved means a property's value ($wire, which includes edits not sent yet) differs from its
 * starting point. Empty and missing count as the same, and numbers compare as text, as the server
 * does when it works out what changed.
 */

/** Empty text and null are the same value to a form; numbers arrive as text from inputs. */
function normalize(value) {
    if (value === null || value === undefined || value === '') {
        return null
    }

    return typeof value === 'number' ? String(value) : value
}

/** Deep comparison of two form states. */
export function sameValues(a, b) {
    a = normalize(a)
    b = normalize(b)

    if (a === null || b === null || typeof a !== 'object' || typeof b !== 'object') {
        return a === b
    }

    const keys = new Set([...Object.keys(a), ...Object.keys(b)])

    return [...keys].every((key) => sameValues(a[key], b[key]))
}

function copy(value) {
    return value === undefined ? undefined : JSON.parse(JSON.stringify(value))
}

/** Every screen with a guard, so leaving asks once however many forms have changes. */
const guards = new Set()
let leavingOnPurpose = false

function anyChanges() {
    return [...guards].some((guard) => guard.isPending() === false && guard.hasChanges())
}

window.addEventListener('beforeunload', (event) => {
    if (! leavingOnPurpose && anyChanges()) {
        event.preventDefault()
        event.returnValue = ''
    }
})

document.addEventListener('livewire:navigate', (event) => {
    if (leavingOnPurpose || ! anyChanges()) {
        return
    }

    const message = [...guards].find((guard) => guard.hasChanges())?.leaveMessage ?? ''

    if (! window.confirm(message)) {
        event.preventDefault()
    }
})

export function lynxUnsaved(saves = {}, against = {}) {
    return {
        // Declared here: Alpine sets an undeclared property on the outermost scope, which every
        // guard on the screen shares (the General screen has two forms).
        fields: [],
        baseline: {},
        pending: 0,
        edits: 0,
        stopWatching: null,
        leaveMessage: '',

        init() {
            this.fields = [...new Set([...Object.values(saves).flat(), ...Object.keys(against)])]
            this.fields.filter((field) => ! (field in against)).forEach((field) => {
                this.baseline[field] = copy(this.$wire[field])
            })
            this.leaveMessage = this.$root.querySelector('[data-unsaved-leave]')?.dataset.unsavedLeave ?? ''
            this.stopWatching = this.watchCommits()
            // A key added to an empty list (PHP's [] arrives as an array) changes no reactive
            // property Alpine tracks, so each edit in the form asks for a new check.
            const edited = () => this.edits++
            this.$root.addEventListener('input', edited)
            this.$root.addEventListener('change', edited)
            guards.add(this)
        },

        destroy() {
            guards.delete(this)
            this.stopWatching?.()
        },

        /**
         * Calls to the server can end in a redirect (a save that opens the new record, a delete),
         * which must leave without asking. A successful save moves its properties' starting point.
         */
        watchCommits() {
            return this.$wire.$interceptMessage(({ message, onSuccess, onFinish }) => {
                const methods = Array.from(message.actions ?? []).map((action) => action.name)

                if (methods.length === 0) {
                    return
                }

                this.pending++
                onFinish(() => this.pending--)
                onSuccess(({ payload, onMorphed }) => {
                    const snapshot = typeof payload.snapshot === 'string' ? JSON.parse(payload.snapshot) : payload.snapshot
                    const errors = snapshot?.memo?.errors ?? {}

                    if (Object.keys(errors).length > 0) {
                        return
                    }

                    onMorphed(() => methods.flatMap((method) => saves[method] ?? []).forEach((field) => {
                        if (! (field in against)) {
                            this.baseline[field] = copy(this.$wire[field])
                        }
                    }))
                })
            })
        },

        isPending() {
            return this.pending > 0
        },

        hasChanges() {
            // Read so that each edit runs the check again (see init).
            void this.edits

            return this.fields.some((field) => {
                const start = field in against ? this.$wire[against[field]] : this.baseline[field]

                return ! sameValues(this.$wire[field], start)
            })
        },

        /**
         * The screen's own save button: the one marked data-lynx-save, or the first inside it. A
         * button outside a form root counts when its form attribute names the root's id.
         */
        saveButton() {
            const outside = this.$root.id ? [...document.querySelectorAll(`[data-lynx-save][form="${this.$root.id}"]`)] : []
            const marked = [...new Set([...this.$root.querySelectorAll('[data-lynx-save]'), ...outside])]

            if (marked.length !== 1) {
                return null
            }

            return marked[0].matches('button') ? marked[0] : marked[0].querySelector('button')
        },

        saveLabel() {
            return this.saveButton()?.textContent.trim() ?? ''
        },

        save() {
            this.saveButton()?.click()
        },

        /** Loads the screen again, as it is stored. */
        discard() {
            leavingOnPurpose = true
            window.location.reload()
        },

        /** Cmd/Ctrl+S saves where the screen offers a save button. */
        saveShortcut(event) {
            event.preventDefault()

            if (this.$root.querySelector('[data-lynx-save]')) {
                this.$wire.save()
            }
        },
    }
}
