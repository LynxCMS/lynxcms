<?php

declare(strict_types=1);

/**
 * Video addresses and the player each one plays in, for the editor's preview (JavaScript) and
 * <x-lynx-embed> (PHP): both tests read this list, so the two sets of rules stay the same.
 *
 * @return array<string, array{0: string, 1: string}> address, player
 */
function videoAddresses(): array
{
    return [
        'YouTube' => ['https://www.youtube.com/watch?v=iGgug8_Tn1M', 'https://www.youtube-nocookie.com/embed/iGgug8_Tn1M'],
        'YouTube with a start time' => ['https://youtu.be/iGgug8_Tn1M?t=1m30s', 'https://www.youtube-nocookie.com/embed/iGgug8_Tn1M?start=90'],
        'YouTube Shorts' => ['https://youtube.com/shorts/iGgug8_Tn1M', 'https://www.youtube-nocookie.com/embed/iGgug8_Tn1M'],
        'Vimeo' => ['https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871?dnt=1'],
        'Vimeo, unlisted' => ['https://vimeo.com/76979871/8272103f6e', 'https://player.vimeo.com/video/76979871?dnt=1&h=8272103f6e'],
        'Vimeo, a channel' => ['https://vimeo.com/channels/staffpicks/76979871', 'https://player.vimeo.com/video/76979871?dnt=1'],
        'Dailymotion' => ['https://www.dailymotion.com/video/x8abc12', 'https://www.dailymotion.com/embed/video/x8abc12'],
        'Dailymotion, short' => ['https://dai.ly/x8abc12', 'https://www.dailymotion.com/embed/video/x8abc12'],
        'Loom' => ['https://www.loom.com/share/0123456789abcdef0123456789abcdef', 'https://www.loom.com/embed/0123456789abcdef0123456789abcdef'],
    ];
}

/**
 * Addresses that are no known video.
 *
 * @return array<string, array{0: string}>
 */
function otherAddresses(): array
{
    return [
        'another site' => ['https://example.com/watch?v=iGgug8_Tn1M'],
        'a look-alike host' => ['https://youtube.com.example.com/watch?v=iGgug8_Tn1M'],
        'an id with other characters' => ['https://www.youtube.com/watch?v=iGgug8"><b>'],
        'not an address' => ['iGgug8_Tn1M'],
        'another scheme' => ['javascript://www.youtube.com/watch?v=iGgug8_Tn1M'],
    ];
}
