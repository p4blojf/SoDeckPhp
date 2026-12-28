<?php

declare(strict_types=1);

namespace App\Web;

use App\FavoritePreferences;
use App\Locale;
use App\NowPlaying;
use App\Sonos;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Session\SessionInterface;

final readonly class Controller
{
    public function __construct(
        private Sonos $sonos,
        private NowPlaying $playback,
        private FavoritePreferences $favoritePreferences,
        private SessionInterface $session,
        private CsrfTokenInterface $csrf,
        private ResponseFactoryInterface $responses,
    ) {}

    public function oauthRelay(): ResponseInterface
    {
        $response = $this->responses->createResponse()
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store');
        $response->getBody()->write(file_get_contents(dirname(__DIR__, 2) . '/public/oauth-relay.html'));
        return $response;
    }

    public function home(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        if ($this->sonos->usesRelay()) {
            // Some relay versions prepend "/?" to location.search, producing "/??state=...".
            $rawQuery = $request->getUri()->getQuery();
            if (str_starts_with($rawQuery, '?')) {
                parse_str(substr($rawQuery, 1), $query);
            }
            if (isset($query['code']) || isset($query['error'])) {
                return $this->finishAuthorization($query);
            }
        }

        $error = $this->session->pull('error');
        $households = $groups = $players = $favorites = $nowPlaying = $roomVolumes = [];
        $household = $group = '';
        $hiddenFavorites = [];
        $sonosVerified = false;

        if ($this->sonos->connected()) {
            try {
                $households = $this->sonos->api('/households')['households'] ?? [];
                $sonosVerified = true;
                $household = $this->selectId($households, $query['household'] ?? null);
                if ($household !== '') {
                    $prefix = '/households/' . rawurlencode($household);
                    $topology = $this->sonos->api($prefix . '/groups');
                    $groups = $topology['groups'] ?? [];
                    $players = array_column($topology['players'] ?? [], 'name', 'id');
                    $nowPlaying = $this->playback->forGroups($groups);
                    $preferred = null;
                    foreach ($nowPlaying as $id => $item) {
                        if ($item['state'] === 'playing') {
                            $preferred = $id;
                            break;
                        }
                        if ($preferred === null && $item['state'] === 'paused' && $item['title'] !== '') {
                            $preferred = $id;
                        }
                    }
                    $group = $this->selectId($groups, $query['group'] ?? $preferred);
                    $roomVolumes = $this->sonos->roomVolumes(array_keys($players));
                    $favorites = $this->sonos->api($prefix . '/favorites')['items'] ?? [];
                    $hiddenFavorites = $this->favoritePreferences->hidden($household);
                }
                if ($group !== '') {
                    $nowPlaying[$group] = $this->playback->withStatus($nowPlaying[$group] ?? [], $group);
                }
            } catch (RuntimeException $exception) {
                $error ??= $exception->getMessage();
            }
        }

        $csrf = $this->csrf->getValue();
        $configured = $this->sonos->configured();
        $usesRelay = $this->sonos->usesRelay();
        $connected = $this->sonos->connected();
        $translator = Locale::forRequest($request);
        $response = $this->responses->createResponse()
            ->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Content-Language', $translator->getLocale())
            ->withHeader('Vary', 'Accept-Language')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Frame-Options', 'DENY');
        ob_start();
        require __DIR__ . '/dashboard.php';
        $response->getBody()->write((string) ob_get_clean());

        return $response;
    }

    public function nowPlaying(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $household = $this->field($query, 'household');
        $group = $this->field($query, 'group');
        $status = 200;
        $items = [];
        if (!$this->sonos->connected() || $household === '') {
            $status = $this->sonos->connected() ? 400 : 401;
        } else {
            try {
                $groups = $this->sonos->api('/households/' . rawurlencode($household) . '/groups')['groups'] ?? [];
                $items = $this->playback->forGroups($groups);
                if (isset($items[$group])) {
                    $items[$group] = $this->playback->withStatus($items[$group], $group);
                }
            } catch (RuntimeException) {
                $status = $this->sonos->connected() ? 502 : 401;
            }
        }

        $response = $this->responses->createResponse($status)
            ->withHeader('Content-Type', 'application/json; charset=UTF-8')
            ->withHeader('Cache-Control', 'no-store');
        $response->getBody()->write(json_encode((object) $items, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));

        return $response;
    }

    public function command(ServerRequestInterface $request): ResponseInterface
    {
        $form = (array) $request->getParsedBody();
        $household = $this->field($form, 'household');
        $group = $this->field($form, 'group');
        $ajax = $request->getHeaderLine('Accept') === 'application/json';
        $operation = $this->field($form, 'operation');
        try {
            if ($operation === 'connect') {
                //echo $this->sonos->connect();die();
                return $this->redirect($this->sonos->connect());
            }
            if ($operation === 'completeRelay') {
                $this->sonos->completeFromRelay(trim($this->field($form, 'relayUrl')));
                return $this->redirect('/');
            }
            if ($operation === 'disconnect') {
                $this->sonos->disconnect();
                $this->session->regenerateId();
                return $this->redirect('/');
            }

            if ($household === '') {
                throw new RuntimeException('Selecciona un sistema Sonos.');
            }
            if ($operation === 'hideFavorite' || $operation === 'showFavorite') {
                $favorite = $this->field($form, 'favorite');
                $items = $this->sonos->api('/households/' . rawurlencode($household) . '/favorites')['items'] ?? [];
                if (!in_array($favorite, array_column($items, 'id'), true)) {
                    throw new RuntimeException('El favorito ya no está disponible en Sonos.');
                }
                $this->favoritePreferences->setHidden($household, $favorite, $operation === 'hideFavorite');
                return $this->commandResult($ajax, $this->location($household, $group));
            }
            if ($operation === 'roomVolume' || $operation === 'roomMute') {
                $player = $this->field($form, 'player');
                if ($player === '') {
                    throw new RuntimeException('Selecciona una habitación.');
                }
                $path = '/players/' . rawurlencode($player) . '/playerVolume';
                if ($operation === 'roomVolume') {
                    $this->sonos->api($path, ['volume' => $this->volume($form)]);
                } else {
                    $this->sonos->api($path . '/mute', ['muted' => $this->field($form, 'muted') === '1']);
                }
                return $this->commandResult($ajax, $this->location($household, $group));
            }
            if ($operation === 'group') {
                $members = $form['players'] ?? [];
                if (!is_array($members) || !$members || count($members) > 32
                    || array_filter($members, static fn($id) => !is_string($id) || $id === '')
                ) {
                    throw new RuntimeException('Selecciona al menos una habitación.');
                }
                $groupPath = '/households/' . rawurlencode($household) . '/groups/createGroup';
                $result = $this->sonos->api($groupPath, ['playerIds' => array_values(array_unique($members))]);
                return $this->commandResult($ajax, $this->location($household, $result['group']['id'] ?? ''));
            }
            if ($group === '') {
                throw new RuntimeException('Selecciona un grupo.');
            }
            $prefix = '/groups/' . rawurlencode($group);
            match ($operation) {
                'play', 'pause', 'skipToNextTrack', 'skipToPreviousTrack' =>
                    $this->sonos->api($prefix . '/playback/' . $operation, []),
                'seek' => $this->seek($prefix, $form),
                'playMode' => $this->sonos->api($prefix . '/playback/playMode', ['playModes' => $this->playMode($form)]),
                'favorite' => $this->sonos->api($prefix . '/favorites', [
                    'favoriteId' => $this->field($form, 'favorite'),
                    'playOnCompletion' => true,
                ]),
                default => throw new RuntimeException('Acción desconocida.'),
            };
        } catch (RuntimeException $exception) {
            if ($ajax) {
                $status = !$this->sonos->connected() ? 401 : ($exception->getCode() ?: 422);
                $message = Locale::error(Locale::forRequest($request), $exception->getMessage());
                return $this->commandJson($status, ['error' => $message]);
            }
            $this->session->set('error', $exception->getMessage());
        }

        return $this->commandResult($ajax, $this->location($household, $group));
    }

    private function commandResult(bool $ajax, string $location): ResponseInterface
    {
        return $ajax ? $this->commandJson(200, ['location' => $location]) : $this->redirect($location);
    }

    private function commandJson(int $status, array $data): ResponseInterface
    {
        $response = $this->responses->createResponse($status)
            ->withHeader('Content-Type', 'application/json; charset=UTF-8')
            ->withHeader('Cache-Control', 'no-store');
        $response->getBody()->write(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        return $response;
    }

    public function callback(ServerRequestInterface $request): ResponseInterface
    {
        return $this->finishAuthorization($request->getQueryParams());
    }

    private function finishAuthorization(array $query): ResponseInterface
    {
        try {
            $this->sonos->complete($query);
        } catch (RuntimeException $exception) {
            $this->session->set('error', $exception->getMessage());
        }

        return $this->redirect('/');
    }

    private function selectId(array $items, mixed $requested): string
    {
        $ids = array_column($items, 'id');
        return in_array($requested, $ids, true) ? $requested : ($ids[0] ?? '');
    }

    private function field(array $form, string $key): string
    {
        return is_string($form[$key] ?? null) ? $form[$key] : '';
    }

    private function volume(array $form): int
    {
        $value = filter_var($this->field($form, 'volume'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 100],
        ]);
        if ($value === false) {
            throw new RuntimeException('El volumen debe estar entre 0 y 100.');
        }

        return $value;
    }

    private function seek(string $prefix, array $form): array
    {
        $position = filter_var($this->field($form, 'position'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 2147483647],
        ]);
        if ($position === false) {
            throw new RuntimeException('La posición de reproducción no es válida.');
        }
        $status = $this->sonos->api($prefix . '/playback');
        if (empty($status['availablePlaybackActions']['canSeek'])) {
            throw new RuntimeException('La fuente actual no permite cambiar la posición.', 409);
        }

        $metadata = $this->sonos->api($prefix . '/playbackMetadata');
        $trackKey = $this->field($form, 'trackKey');
        if ($trackKey === '' || !hash_equals(NowPlaying::trackKey($metadata), $trackKey)) {
            throw new RuntimeException('La pista cambió mientras movías el control. Inténtalo en la pista actual.', 409);
        }
        $duration = (int) ($metadata['currentItem']['track']['durationMillis'] ?? 0);
        if ($duration <= 0) {
            throw new RuntimeException('La fuente actual no permite cambiar la posición.', 409);
        }
        return $this->sonos->api($prefix . '/playback/seek', ['positionMillis' => min($position, $duration - 1)]);
    }

    private function playMode(array $form): array
    {
        $mode = $this->field($form, 'mode');
        $value = $this->field($form, 'enabled');
        if (!in_array($mode, ['shuffle', 'repeat', 'repeatOne', 'crossfade'], true) || !in_array($value, ['0', '1'], true)) {
            throw new RuntimeException('El modo de reproducción no es válido.');
        }
        return [$mode => $value === '1'];
    }

    private function location(string $household, string $group): string
    {
        return '/?' . http_build_query(['household' => $household, 'group' => $group]);
    }

    private function redirect(string $location): ResponseInterface
    {
        return $this->responses->createResponse(303)
            ->withHeader('Location', $location)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Referrer-Policy', 'no-referrer');
    }
}
