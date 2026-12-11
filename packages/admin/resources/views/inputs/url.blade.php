{{--
    A web address. One of a video on YouTube, Vimeo, Dailymotion or Loom, or of a post on X, shows
    a player above the input (lynxVideoPreview, the admin's JS), built from the video's id alone. The admin sends no
    referrer to other sites, and YouTube's player refuses to play without one: the iframe sends
    the admin's origin, as a site embedding the video would.
--}}
<div class="grid gap-2" x-data="lynxVideoPreview(@js($model))" data-video-preview>
    <template x-if="src">
        <div class="bg-muted w-full overflow-hidden rounded-md border" :class="isPost ? 'h-[40rem] max-w-[550px]' : 'aspect-video max-w-xl'">
            <iframe :src="src" title="{{ __('lynx-admin::inputs.video_preview') }}" class="size-full" loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allow="autoplay; encrypted-media; fullscreen; picture-in-picture" allowfullscreen
                    sandbox="allow-scripts allow-same-origin allow-presentation allow-popups allow-popups-to-escape-sandbox"></iframe>
        </div>
    </template>
    @include('lynx-admin::inputs.text', ['inputType' => 'url'])
</div>
