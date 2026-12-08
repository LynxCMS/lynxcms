/**
 * Alpine component for an edit screen's root: counts the form's unsaved changes, shows them in a
 * bar with Discard and the screen's own save button, and asks before the screen is left with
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
 * does when it works out what changed. Each differing leaf value counts as one change.
 */

/** Empty text and null are the same value to a form; numbers arrive as text from inputs. */
function normalize(value) {
    if (value === null || value === undefined || value === '') {
        return null
    }

    return typeof value === 'number' ? String(value) : value
}

/** How many leaf values differ between two form states. */
export function countChanges(a, b) {
    a = normalize(a)
    b = normalize(b)

    if (a === null || b === null || typeof a !== 'object' || typeof b !== 'object') {
        // An object against nothing counts its values that are not empty.
        if (a !== null && typeof a === 'object') {
            return countChanges(a, {})
        }

        if (b !== null && typeof b === 'object') {
            return countChanges({}, b)
        }

        return a === b ? 0 : 1
    }

    const keys = new Set([...Object.keys(a), ...Object.keys(b)])

    return [...keys].reduce((total, key) => total + countChanges(a[key], b[key]), 0)
}

function copy(value) {
    return value === undefined ? undefined : JSON.parse(JSON.stringify(value))
}

/** Every screen with a guard, so leaving asks once however many forms have changes. */
const guards = new Set()
let leavingOnPurpose = false

function anyChanges() {
    return [...guards].some((guard) => guard.isPending() === false && guard.count() > 0)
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

    const message = [...guards].find((guard) => guard.count() > 0)?.leaveMessage ?? ''

    if (! window.confirm(message)) {
        event.preventDefault()
    }
})

export function lynxUnsaved(saves = {}, against = {}) {
    return {
        baseline: {},
        pending: 0,
        leaveMessage: '',
        wording: {},

        init() {
            this.fields = [...new Set([...Object.values(saves).flat(), ...Object.keys(against)])]
            this.fields.filter((field) => ! (field in against)).forEach((field) => {
                this.baseline[field] = copy(this.$wire[field])
            })
            this.wording = { ...(this.$root.querySelector('[data-unsaved-bar]')?.dataset ?? {}) }
            this.leaveMessage = this.wording.unsavedLeave ?? ''
            this.stopWatching = this.watchCommits()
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

        count() {
            return this.fields.reduce((total, field) => {
                const start = field in against ? this.$wire[against[field]] : this.baseline[field]

                return total + countChanges(this.$wire[field], start)
            }, 0)
        },

        /** "1 unsaved change", "3 unsaved changes": the bar's data-unsaved-one and -other. */
        label() {
            const count = this.count()
            const text = count === 1 ? this.wording.unsavedOne : this.wording.unsavedOther

            return (text ?? '').replace(':count', count)
        },

        /** The screen's own save button: the one marked data-lynx-save, or the first inside it. */
        saveButton() {
            const marked = this.$root.querySelectorAll('[data-lynx-save]')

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
