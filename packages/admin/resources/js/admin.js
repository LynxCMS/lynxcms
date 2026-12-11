/**
 * Lynx admin scripts, bundled into dist/admin.js (npm run build) and loaded before Livewire
 * starts Alpine.
 */
import { Editor } from '@tiptap/core'
import StarterKit from '@tiptap/starter-kit'
import Link from '@tiptap/extension-link'
import { Placeholder } from '@tiptap/extensions'
import { lynxUnsaved } from './unsaved.js'
import { lynxEditorSection } from './editor-section.js'
import { registerBlatUI } from './blatui-core.js'
import { registerShortcuts } from './shortcuts.js'
import { lynxPasskeyRegister, lynxPasskeyVerify } from './passkeys.js'
import { keepFieldErrorsLinked } from './field-errors.js'
import { lynxNotices } from './notices.js'
import { lynxUploadZone } from './upload-zone.js'
import { lynxVideoFrame } from './video-frame.js'
import { lynxVideoPreview } from './video-embeds.js'
import { shrinkImage } from './image-shrink.js'
import { TOOLS, TOOL_EXTENSIONS } from './rich-text-tools.js'

/** Block tags that start a new line in the HTML view, so the markup reads one block per line. */
const BLOCK_END = /(<\/(?:p|h[1-6]|li|ul|ol|blockquote|pre|div|table|tr)>|<hr\s*\/?>|<br\s*\/?>)(?!\n)/gi

/** The editor's HTML with a line break after each block, for reading and editing it as source. */
function readableHtml(html) {
    return (html || '').replace(BLOCK_END, '$1\n').replace(/(<(?:ul|ol)>)(?!\n)/gi, '$1\n').trim()
}

/**
 * Links keep the title, target and rel the link dialog sets; no defaults are added. A link to a
 * page also keeps the page's id as data-page, so the site can follow the page when it moves.
 */
const LynxLink = Link.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            title: { default: null },
            page: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-page'),
                renderHTML: (attributes) => (attributes.page ? { 'data-page': attributes.page } : {}),
            },
        }
    },
}).configure({ openOnClick: false, autolink: true, protocols: ['mailto', 'tel'], HTMLAttributes: { target: null, rel: null } })

/** Rich text editors waiting for the link dialog (LinkDialog), by request id. */
const linkRequests = new Map()
let linkRequestCount = 0

window.addEventListener('lynx-link-chosen', (event) => {
    const chosen = event.detail ?? {}
    const apply = linkRequests.get(chosen.requestId)
    linkRequests.delete(chosen.requestId)
    apply?.(chosen)
})

/**
 * Alpine component for html textareas: a Tiptap editor bound to a Livewire property.
 * Usage: x-data="lynxRichText($wire.$entangle('values.body.default', false), false, 'Placeholder', 'label-id', { pageId: 12, language: 'pt' })"
 * The last argument tells the link dialog which page's files to offer and which language's
 * page addresses to use. The editor object stays outside Alpine's reactive state: ProseMirror
 * must not be proxied.
 */
function lynxRichText(model, disabled, placeholder, labelledBy, linkContext = {}) {
    let editor = null

    return {
        value: model,
        active: {},
        /** The HTML view: the markup in a textarea, edited as it is; the server cleans it on save. */
        isSource: false,
        source: '',

        init() {
            editor = new Editor({
                element: this.$refs.editor,
                editable: ! disabled,
                content: this.value || '',
                extensions: [
                    StarterKit.configure({
                        heading: { levels: [2, 3, 4] },
                        // Otherwise an empty paragraph is kept after headings and stored with the content.
                        trailingNode: false,
                        link: false,
                    }),
                    LynxLink,
                    ...TOOL_EXTENSIONS,
                    Placeholder.configure({ placeholder: placeholder || '' }),
                ],
                editorProps: {
                    attributes: { class: 'lynx-richtext-content', role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': labelledBy },
                },
                onUpdate: ({ editor: current }) => {
                    this.value = current.isEmpty ? '' : current.getHTML()
                    this.refresh()
                },
                onSelectionUpdate: () => this.refresh(),
            })

            // Livewire changed the value (after Save or Reload): show it without echoing it back.
            this.$watch('value', (value) => {
                const current = editor.isEmpty ? '' : editor.getHTML()

                if ((value || '') !== current) {
                    editor.commands.setContent(value || '', { emitUpdate: false })
                }
            })

            this.refresh()
        },

        destroy() {
            editor?.destroy()
            editor = null
        },

        /**
         * Switches between the editor and its HTML. What is typed in the HTML view is the field's
         * value as it is; back in the editor, markup the editor doesn't know stays until the text is
         * edited there, when the editor keeps only what it knows.
         */
        toggleSource() {
            if (! this.isSource) {
                this.source = readableHtml(this.value)
                this.isSource = true

                return
            }

            this.isSource = false
            editor.commands.setContent(this.value || '', { emitUpdate: false })
            this.refresh()
        },

        /** Typing in the HTML view: the field's value follows, without the editor rewriting it. */
        sourceChanged() {
            this.value = this.source.trim()
        },

        run(tool) {
            const { command, attributes } = TOOLS[tool]
            editor.chain().focus()[command](attributes).run()
            this.refresh()
        },

        /** Opens the link dialog with the link under the cursor (or the selected text). */
        link() {
            const requestId = `link-${++linkRequestCount}`
            editor.chain().focus().extendMarkRange('link').run()
            const { from, to } = editor.state.selection
            const text = editor.state.doc.textBetween(from, to, ' ')
            const current = editor.getAttributes('link')
            linkRequests.set(requestId, (chosen) => this.applyLink(chosen, from, to, text))
            window.Livewire.dispatch('lynx-link-open', {
                requestId,
                href: current.href || '',
                text,
                title: current.title || '',
                target: current.target || '',
                rel: current.rel || '',
                page: current.page ? String(current.page) : '',
                pageId: linkContext.pageId ?? null,
                language: linkContext.language || '',
            })
        },

        /** The dialog's answer: an empty href removes the link; new text replaces the selection. */
        applyLink(chosen, from, to, previousText) {
            const chain = editor.chain().focus().setTextSelection({ from, to })

            if (!chosen.href) {
                chain.extendMarkRange('link').unsetLink().run()
            } else {
                const attrs = { href: chosen.href, title: chosen.title || null, target: chosen.target || null, rel: chosen.rel || null, page: chosen.page ? String(chosen.page) : null }
                const text = chosen.text || previousText || chosen.href

                text === previousText && from !== to
                    ? chain.setLink(attrs).run()
                    : chain.insertContentAt({ from, to }, { type: 'text', text, marks: [{ type: 'link', attrs }] }).run()
            }

            this.refresh()
        },

        undo() {
            editor.chain().focus().undo().run()
        },

        redo() {
            editor.chain().focus().redo().run()
        },

        refresh() {
            const active = {}

            for (const [tool, { isActive }] of Object.entries(TOOLS)) {
                active[tool] = isActive(editor)
            }

            active.link = editor.isActive('link')
            this.active = active
        },
    }
}

/** Attributes on <html> that BlatUI's theme store reads and writes, by store key. */
const THEME_ATTRIBUTES = {
    base: 'data-base',
    preset: 'data-theme',
    radius: 'data-radius',
    font: 'data-font',
    fontHeading: 'data-font-heading',
    shadow: 'data-shadow',
    spacing: 'data-spacing',
    tracking: 'data-tracking',
    inputStyle: 'data-input-style',
}

/** The light, dark or system scheme a user picked in the user menu, kept in this browser. */
const COLOR_SCHEME_KEY = 'lynx:color-scheme'
const COLOR_SCHEMES = ['light', 'dark', 'system']

function pickedColorScheme() {
    try {
        const scheme = localStorage.getItem(COLOR_SCHEME_KEY)

        return COLOR_SCHEMES.includes(scheme) ? scheme : null
    } catch {
        return null
    }
}

const TRANSLATION_HINTS_KEY = 'lynx:translation-hints'

/** The user menu's translation hints: on or off, remembered per browser (document.blade.php restores it). */
window.lynxTranslationHints = {
    isOn() {
        return document.documentElement.dataset.lynxHints === 'on'
    },

    set(isOn) {
        document.documentElement.dataset.lynxHints = isOn ? 'on' : 'off'

        try {
            localStorage.setItem(TRANSLATION_HINTS_KEY, isOn ? 'on' : 'off')
        } catch {
            // Storage blocked: the choice still applies until the next page load.
        }
    },
}

/** The user menu's appearance choice: current() for the menu, set() to switch and remember. */
window.lynxColorScheme = {
    current() {
        return pickedColorScheme() ?? document.documentElement.dataset.lynxTheme ?? 'system'
    },

    set(scheme) {
        if (!COLOR_SCHEMES.includes(scheme)) {
            return
        }

        try {
            localStorage.setItem(COLOR_SCHEME_KEY, scheme)
        } catch {
            // Storage blocked: the choice still applies until the next page load.
        }

        const theme = window.Alpine.store('theme')
        Object.assign(theme, { darkMode: 'system', mode: scheme })
        theme.apply()
    },
}

/**
 * The admin's look comes from config (lynx-admin.theme and lynx-admin.appearance, rendered on
 * <html>), not from BlatUI's localStorage choices, so every user sees what the site configured.
 * The one exception is the colour scheme a user picked in the user menu.
 * Read before BlatUI registers: its theme store resets these attributes as soon as it starts.
 */
function configuredTheme() {
    const root = document.documentElement
    const picked = pickedColorScheme()
    const scheme = picked ?? root.dataset.lynxTheme
    const theme = { darkMode: picked !== null || scheme === 'system' ? 'system' : false, mode: scheme }

    for (const [key, attribute] of Object.entries(THEME_ATTRIBUTES)) {
        if (root.hasAttribute(attribute)) {
            theme[key] = root.getAttribute(attribute)
        }
    }

    return theme
}

// Once per page load: the listener stays on the document across Livewire's page changes.
registerShortcuts()
keepFieldErrorsLinked()

document.addEventListener('alpine:init', () => {
    const configured = configuredTheme()
    registerBlatUI(window.Alpine)
    const theme = window.Alpine.store('theme')
    Object.assign(theme, configured)
    theme.apply()
    window.Alpine.data('lynxRichText', lynxRichText)
    window.Alpine.data('lynxUnsaved', lynxUnsaved)
    window.Alpine.data('lynxEditorSection', lynxEditorSection)
    window.Alpine.data('lynxPasskeyRegister', lynxPasskeyRegister)
    window.Alpine.data('lynxPasskeyVerify', lynxPasskeyVerify)
    window.Alpine.data('lynxNotices', lynxNotices)
    window.Alpine.data('lynxUploadZone', lynxUploadZone)
    window.Alpine.data('lynxVideoFrame', lynxVideoFrame)
    window.Alpine.data('lynxVideoPreview', lynxVideoPreview)
})

/** A field name made from a label, as the New field screen suggests it: "Opening hours" becomes "opening_hours". */
// Scales an image file down before uploading; modules' upload screens may use it too.
window.lynxShrinkImage = shrinkImage

window.lynxFieldName = (label) => String(label ?? '')
    .normalize('NFD').replace(/\p{Diacritic}/gu, '')
    .toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '')
    .replace(/^(\d)/, 'f_$1');
