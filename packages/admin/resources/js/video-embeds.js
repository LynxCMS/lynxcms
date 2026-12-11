/**
 * A URL field's video preview: when its address is a video on a known site (or a post on X), the player's address
 * for that video. The player's address is built from the video's id alone, checked against the
 * site's id format, so nothing else from the typed address reaches the iframe.
 */

/** Hosts by site, without "www." and "m.". */
const HOSTS = {
    youtube: ['youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'youtu.be'],
    vimeo: ['vimeo.com', 'player.vimeo.com'],
    dailymotion: ['dailymotion.com', 'dai.ly'],
    loom: ['loom.com'],
    x: ['x.com', 'twitter.com', 'mobile.twitter.com', 'mobile.x.com'],
}

/**
 * X has no player address for a video alone: its widgets script turns a post into an iframe of
 * this page, which is loaded here directly, so no script of X's runs in the admin. X doesn't
 * document this address; the preview stops working if X changes it.
 */
export const X_POST_PLAYER = 'https://platform.twitter.com/embed/Tweet.html'

const YOUTUBE_ID = /^[A-Za-z0-9_-]{11}$/
const VIMEO_ID = /^\d+$/
const VIMEO_HASH = /^[0-9a-f]+$/
const DAILYMOTION_ID = /^x[A-Za-z0-9]+$/
const LOOM_ID = /^[0-9a-f]{32}$/
const X_POST_ID = /^\d{1,20}$/

/**
 * @param {string} address
 * @returns {string|null} the player's address, or null when the address is no known video
 */
export function videoEmbed(address) {
    let url

    try {
        url = new URL(String(address ?? '').trim())
    } catch {
        return null
    }

    if (url.protocol !== 'https:' && url.protocol !== 'http:') {
        return null
    }

    const host = url.hostname.toLowerCase().replace(/^(www|m)\./, '')
    const path = url.pathname.split('/').filter(Boolean)
    const site = Object.keys(HOSTS).find((name) => HOSTS[name].includes(host))
    const builders = { youtube, vimeo, dailymotion, loom, x }

    return site === undefined ? null : builders[site](url, host, path)
}

function youtube(url, host, path) {
    const id = host === 'youtu.be' ? path[0]
        : ['embed', 'shorts', 'live', 'v'].includes(path[0]) ? path[1]
        : path[0] === 'watch' ? url.searchParams.get('v')
        : null

    if (! YOUTUBE_ID.test(id ?? '')) {
        return null
    }

    const start = seconds(url.searchParams.get('t') ?? url.searchParams.get('start'))

    return `https://www.youtube-nocookie.com/embed/${id}` + (start > 0 ? `?start=${start}` : '')
}

/** "90", "90s" or "1h2m30s" in seconds; 0 when it is none of these. */
function seconds(value) {
    const parts = /^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/.exec(value ?? '')

    return parts === null ? 0 : (Number(parts[1] ?? 0) * 3600) + (Number(parts[2] ?? 0) * 60) + Number(parts[3] ?? 0)
}

function vimeo(url, host, path) {
    // vimeo.com/76979871, vimeo.com/76979871/8272103f6e (unlisted), vimeo.com/channels/staffpicks/76979871,
    // player.vimeo.com/video/76979871?h=8272103f6e
    const at = path.findIndex((part) => VIMEO_ID.test(part))
    const id = at === -1 ? null : path[at]
    const hash = url.searchParams.get('h') ?? (host === 'vimeo.com' ? path[at + 1] : null)

    if (id === null) {
        return null
    }

    return `https://player.vimeo.com/video/${id}?dnt=1` + (VIMEO_HASH.test(hash ?? '') ? `&h=${hash}` : '')
}

function dailymotion(url, host, path) {
    const id = host === 'dai.ly' ? path[0] : (path[0] === 'video' ? path[1] : path[0] === 'embed' && path[1] === 'video' ? path[2] : null)
    // Dailymotion's addresses add the title after the id: /video/x8abc12_some-title in older links.
    const bare = (id ?? '').split('_')[0]

    return DAILYMOTION_ID.test(bare) ? `https://www.dailymotion.com/embed/video/${bare}` : null
}

function loom(url, host, path) {
    return ['share', 'embed'].includes(path[0]) && LOOM_ID.test(path[1] ?? '') ? `https://www.loom.com/embed/${path[1]}` : null
}

function x(url, host, path) {
    // x.com/n8n_io/status/2131359055113584799, with /video/1 or /photo/1 after it in some links.
    return path[1] === 'status' && X_POST_ID.test(path[2] ?? '') ? `${X_POST_PLAYER}?id=${path[2]}&dnt=true` : null
}

/**
 * The preview beside a URL field's input (the admin's url input): follows the field's value in
 * Livewire, so typing, pasting, switching language and discarding changes all update it.
 */
export function lynxVideoPreview(model) {
    return {
        src: null,

        /** An X post, taller than a video and as wide as X draws it. */
        get isPost() {
            return (this.src ?? '').startsWith(X_POST_PLAYER)
        },

        init() {
            this.$watch(() => this.$wire.$get(model), (value) => { this.src = videoEmbed(value) })
            this.src = videoEmbed(this.$wire.$get(model))
        },
    }
}
