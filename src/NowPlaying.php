<?php

declare(strict_types=1);

namespace App;

final readonly class NowPlaying
{
    public function __construct(private Sonos $sonos) {}

    public function forGroups(array $groups): array
    {
        $groupIds = [];
        foreach ($groups as $group) {
            if (($group['playbackState'] ?? '') !== 'PLAYBACK_STATE_IDLE') {
                $groupIds[] = $group['id'];
            }
        }
        $details = $this->sonos->playbackMetadata($groupIds);
        $items = [];
        foreach ($groups as $group) {
            $id = $group['id'];
            $metadata = $details[$id] ?? [];
            $track = $metadata['currentItem']['track'] ?? [];
            $next = $metadata['nextItem']['track'] ?? [];
            $container = $metadata['container'] ?? [];
            $items[$id] = [
                'state' => match ($group['playbackState'] ?? '') {
                    'PLAYBACK_STATE_PLAYING' => 'playing',
                    'PLAYBACK_STATE_PAUSED' => 'paused',
                    'PLAYBACK_STATE_BUFFERING' => 'buffering',
                    default => 'idle',
                },
                'title' => $track['name'] ?? $metadata['streamInfo'] ?? $container['name'] ?? '',
                'artist' => $track['artist']['name'] ?? '',
                'artwork' => self::artwork($track['imageUrl'] ?? $track['album']['imageUrl'] ?? $container['imageUrl'] ?? ''),
                'duration' => (int) ($track['durationMillis'] ?? 0),
                'trackKey' => self::trackKey($metadata),
                'next' => [
                    'title' => $next['name'] ?? '',
                    'artist' => $next['artist']['name'] ?? '',
                ],
            ];
        }

        return $items;
    }

    public function withStatus(array $item, string $group): array
    {
        try {
            $status = $this->sonos->api('/groups/' . rawurlencode($group) . '/playback');
        } catch (\RuntimeException) {
            return $item;
        }
        $item['position'] = isset($status['positionMillis']) ? (int) $status['positionMillis'] : null;
        $item['modes'] = $status['playModes'] ?? [];
        $item['actions'] = $status['availablePlaybackActions'] ?? [];
        return $item;
    }

    public static function trackKey(array $metadata): string
    {
        $track = $metadata['currentItem']['track'] ?? [];
        $id = $track['id']['objectId'] ?? '';
        $identity = $id !== ''
            ? [$track['id']['serviceId'] ?? '', $id]
            : [$track['name'] ?? '', $track['artist']['name'] ?? '', $track['album']['name'] ?? ''];
        return hash('sha256', serialize($identity));
    }

    public static function artwork(string $url): string
    {
        $parts = parse_url($url);
        return in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) ? $url : '';
    }
}
