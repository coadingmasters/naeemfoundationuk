{{-- Animated click-to-play video card. Param: $videoKey (see config/appeal-videos.php).
     The video is resolved through App\Support\PageVideos so an admin override
     (Admin -> Page Videos) wins over the config default. --}}
@php
    use App\Support\PageVideos;
    use App\Support\VideoSource;

    $v = PageVideos::resolve($videoKey ?? 'default');
    $isEmbed = VideoSource::isEmbed($v['url']);
    $src = $isEmbed ? VideoSource::embedUrl($v['url'], true) : VideoSource::playableUrl($v['url']);

    // A Facebook reel is an upright (9:16) video: show it in an upright frame instead of
    // squeezing it into the wide card, and only start it when the visitor presses play
    // (Facebook's player is unreliable when it is started silently by scrolling).
    $isReel = VideoSource::isFacebook($v['url']) && preg_match('#/reels?/#i', (string) $v['url']);

    // Reels start on the visitor's tap, so they can play with sound (no silent autoplay).
    if ($isReel) {
        $src = VideoSource::embedUrl($v['url'], false).'&autoplay=1';
    }
@endphp

<div class="nf-videocard nf-reveal {{ $isReel ? 'nf-videocard--portrait' : '' }}" data-video-card data-embed="{{ $isEmbed ? '1' : '0' }}" data-src="{{ $src }}" data-autoplay="{{ $isReel ? '0' : '1' }}">
    {{-- Poster --}}
    <img src="{{ asset($v['poster']) }}" alt="{{ $v['title'] }}" class="nf-videocard__poster">
    <span class="nf-videocard__veil" aria-hidden="true"></span>

    {{-- Play button --}}
    <button type="button" class="nf-videocard__play" data-video-play aria-label="Play video: {{ $v['title'] }}">
        <span class="nf-videocard__ring" aria-hidden="true"></span>
        <svg class="nf-videocard__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M8 5.14v13.72a1 1 0 0 0 1.54.84l10.72-6.86a1 1 0 0 0 0-1.68L9.54 4.3A1 1 0 0 0 8 5.14z"/>
        </svg>
    </button>

    {{-- Caption --}}
    <span class="nf-videocard__caption">
        <span class="nf-videocard__eyebrow">Watch</span>
        <span class="nf-videocard__title">{{ $v['title'] }}</span>
    </span>
</div>
