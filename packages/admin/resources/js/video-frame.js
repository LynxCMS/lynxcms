/**
 * Captures the frame a video shows in the media field's player and uploads it as a JPEG to the
 * Livewire property frameUploads.{item key}, which stores it for the page as the video's poster
 * (ADR-0167). A video served from another origin without CORS can't be drawn: that fails here.
 */
const MAX_WIDTH = 1920
const QUALITY = 0.85

export function lynxVideoFrame() {
    return {
        busy: false,
        failed: false,

        async capture(key) {
            const video = this.$root.querySelector('video')

            // HAVE_CURRENT_DATA: the frame on screen is decoded.
            if (! video || video.readyState < 2 || this.busy) {
                return
            }

            this.busy = true
            this.failed = false

            try {
                const blob = await this.frame(video)
                const done = () => { this.busy = false }
                const fail = () => { this.busy = false; this.failed = true }
                this.$wire.upload(`frameUploads.${key}`, new File([blob], 'frame.jpg', { type: 'image/jpeg' }), done, fail)
            } catch {
                this.busy = false
                this.failed = true
            }
        },

        frame(video) {
            const scale = Math.min(1, MAX_WIDTH / video.videoWidth)
            const canvas = document.createElement('canvas')
            canvas.width = Math.round(video.videoWidth * scale)
            canvas.height = Math.round(video.videoHeight * scale)
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height)

            return new Promise((resolve, reject) => {
                canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('No frame'))), 'image/jpeg', QUALITY)
            })
        },
    }
}
