<?php

declare(strict_types=1);

$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $id): string => $escape($translator->translate($id));
$icon = static fn(string $name): string => '<i class="fa-solid fa-' . $escape($name) . '" aria-hidden="true"></i>';
$track = $nowPlaying[$group] ?? [];
$modeControls = [
    'shuffle' => ['Aleatorio', 'shuffle', 'canShuffle'],
    'repeat' => ['Repetir', 'repeat', 'canRepeat'],
    'repeatOne' => ['Repetir pista', 'rotate-right', 'canRepeatOne'],
    'crossfade' => ['Fundido', 'wave-square', 'canCrossfade'],
];
$visibleFavorites = array_filter($favorites, static fn(array $item): bool => !in_array($item['id'], $hiddenFavorites, true));
$mutedFavorites = array_diff_key($favorites, $visibleFavorites);
$stateLabels = array_map($translator->translate(...), [
    'playing' => 'En reproducción', 'paused' => 'En pausa',
    'buffering' => 'Cargando', 'idle' => 'Sin reproducción',
]);
$connectionLabels = array_map($translator->translate(...), [
    'connected' => 'Sonos conectado', 'unavailable' => 'Sonos sin respuesta', 'expired' => 'Vuelve a conectar Sonos',
]);
$emptyTrack = $translator->translate('Sin información de pista');
$hidden = static function () use ($escape, $csrf, $household, $group): void {
    foreach (['_csrf' => $csrf, 'household' => $household, 'group' => $group] as $name => $value) {
        echo '<input type="hidden" name="' . $escape($name) . '" value="' . $escape($value) . '">';
    }
};
?>
<!doctype html>
<html lang="<?= $escape($translator->getLocale()) ?>" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $t('SoDeckPhp · Control Sonos') ?></title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="stylesheet" href="/assets/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/fontawesome/css/fontawesome.min.css">
    <link rel="stylesheet" href="/assets/fontawesome/css/solid.min.css">
    <link rel="stylesheet" href="/assets/sodeckphp.css?v=<?= filemtime(dirname(__DIR__, 2) . '/public/assets/sodeckphp.css') ?>">
</head>
<body>
<header class="border-bottom">
    <div class="sodeckphp-shell py-3 d-flex align-items-center justify-content-between gap-3">
        <a class="brand text-decoration-none text-white" href="/">SoDeckPhp<span></span></a>
        <?php if ($connected): ?>
            <form method="post" action="/command" class="d-flex align-items-center gap-3">
                <span class="connection-status" role="status" data-connection-status="<?= $sonosVerified ? 'connected' : 'unavailable' ?>">
                    <span data-connection-label><?= $escape($connectionLabels[$sonosVerified ? 'connected' : 'unavailable']) ?></span>
                </span>
                <?php $hidden(); ?>
                <button class="btn btn-sm btn-outline-light" name="operation" value="disconnect"><?= $icon('right-from-bracket') ?> <?= $t('Cerrar sesión') ?></button>
            </form>
        <?php endif ?>
    </div>
</header>
<main class="sodeckphp-shell py-4 py-lg-5"
    data-working="<?= $t('Aplicando cambio…') ?>"
    data-command-error="<?= $t('No se pudo completar la acción. Comprueba el estado antes de volver a intentarlo.') ?>"
    data-update-error="<?= $t('Sonos recibió la acción, pero SoDeckPhp no pudo actualizar el panel.') ?>">
    <div class="alert alert-danger" role="alert" data-command-alert hidden></div>
    <span class="visually-hidden" role="status" data-command-status></span>
    <?php if ($error): ?>
        <div class="alert alert-danger" role="alert"><?= $escape(\App\Locale::error($translator, $error)) ?></div>
    <?php endif ?>
    <?php if (!$connected): ?>
        <section class="panel welcome p-4 p-md-5">
            <h1 class="display-4 fw-semibold mb-3"><?= $t('Tu música, en casa.') ?></h1>
            <p class="lead text-body-secondary mb-4"><?= $t('Controla tus habitaciones, ajusta el volumen y reproduce tus favoritos de Sonos.') ?></p>
            <?php if ($configured): ?>
                <form method="post" action="/command">
                    <?php $hidden(); ?>
                    <button class="btn btn-primary px-4" name="operation" value="connect"><?= $icon('link') ?> <?= $t('Conectar con Sonos') ?></button>
                </form>
                <?php if ($usesRelay): ?>
                    <details class="mt-4">
                        <summary><?= $t('Completar conexión si GitHub Pages no vuelve a SoDeckPhp') ?></summary>
                        <form method="post" action="/command" class="mt-3" autocomplete="off">
                            <?php $hidden(); ?>
                            <label for="relayUrl" class="form-label"><?= $t('URL de retorno de GitHub Pages') ?></label>
                            <input class="form-control mb-2" id="relayUrl" type="url" name="relayUrl" required>
                            <button class="btn btn-outline-light" name="operation" value="completeRelay"><?= $icon('arrow-right') ?> <?= $t('Completar conexión') ?></button>
                        </form>
                    </details>
                <?php endif ?>
            <?php else: ?>
                <p class="mb-0 text-body-secondary"><?= $t('Configura la credencial Sonos y la URL de retorno HTTPS en el servidor para conectar tu cuenta.') ?></p>
            <?php endif ?>
        </section>
    <?php else: ?>
        <div class="dashboard-heading mb-4">
            <h1 class="display-6 fw-semibold mb-0"><?= $t('Habitaciones') ?></h1>
            <?php if ($households): ?>
                <nav aria-label="<?= $t('Sistema') ?>" class="slider-controls">
                    <button class="btn btn-outline-light" type="button" data-scroll="-1" aria-label="<?= $t('Anterior') ?>" hidden><?= $icon('chevron-left') ?></button>
                    <div class="slide-strip">
                        <?php foreach ($households as $index => $item): ?>
                            <a class="slide-option" href="<?= $escape('/?' . http_build_query(['household' => $item['id']])) ?>"
                                <?= $household === $item['id'] ? 'aria-current="page"' : '' ?>>
                                <?= $icon('house') ?>
                                <?= $escape($item['name'] ?? $translator->translate('Sistema {number}', ['number' => $index + 1])) ?>
                            </a>
                        <?php endforeach ?>
                    </div>
                    <button class="btn btn-outline-light" type="button" data-scroll="1" aria-label="<?= $t('Siguiente') ?>" hidden><?= $icon('chevron-right') ?></button>
                </nav>
            <?php endif ?>
        </div>
        <div class="dashboard-grid" data-playback-url="<?= $escape('/now-playing?' . http_build_query(['household' => $household, 'group' => $group])) ?>"
            data-playback-labels="<?= $escape(json_encode($stateLabels, JSON_THROW_ON_ERROR)) ?>"
            data-connection-labels="<?= $escape(json_encode($connectionLabels, JSON_THROW_ON_ERROR)) ?>"
            data-empty-track="<?= $escape($emptyTrack) ?>">
            <aside>
                <div class="panel p-3">
                    <nav class="d-grid gap-2" aria-label="<?= $t('Grupos Sonos') ?>">
                    <?php $remainingPlayers = $players; ?>
                    <?php foreach ($groups as $item): ?>
                        <?php
                        $href = '/?' . http_build_query(['household' => $household, 'group' => $item['id']]);
                        $roomTrack = $nowPlaying[$item['id']] ?? [];
                        $state = $roomTrack['state'] ?? 'idle';
                        $members = array_intersect_key($remainingPlayers, array_flip($item['playerIds'] ?? []));
                        $remainingPlayers = array_diff_key($remainingPlayers, $members);
                        $showRoomName = count($members) > 1;
                        ?>
                        <div class="room-card">
                        <a class="room <?= $item['id'] === $group ? 'active' : '' ?>" href="<?= $escape($href) ?>"
                            data-room="<?= $escape($item['id']) ?>"
                            <?= $item['id'] === $group ? 'aria-current="page"' : '' ?>>
                            <span class="room-line">
                                <span class="playback-icon" data-state="<?= $escape($state) ?>" role="img"
                                    aria-label="<?= $escape($stateLabels[$state]) ?>" <?= $state === 'idle' ? 'hidden' : '' ?>><i></i><i></i><i></i></span>
                                <strong><?= $escape($item['name'] ?? $translator->translate('Grupo Sonos')) ?></strong>
                                <small class="room-track" <?= empty($roomTrack['title']) ? 'hidden' : '' ?>><?= $escape($roomTrack['title'] ?? '') ?></small>
                            </span>
                        </a>
                            <?php foreach ($members as $playerId => $name) require __DIR__ . '/room-volume.php'; ?>
                        </div>
                    <?php endforeach ?>
                    <?php if (!$groups): ?><p class="m-2 text-body-secondary"><?= $t('Sonos no devolvió grupos para este sistema.') ?></p><?php endif ?>
                    <?php $showRoomName = true; ?>
                    <?php foreach ($remainingPlayers as $playerId => $name) require __DIR__ . '/room-volume.php'; ?>
                    </nav>
                </div>
                <?php if (count($players) > 1): ?>
                    <details class="panel mt-3 p-3">
                        <summary><?= $t('Agrupar habitaciones') ?></summary>
                        <form method="post" action="/command" class="mt-3" data-sonos-command>
                            <?php $hidden(); ?>
                            <?php foreach ($players as $id => $name): ?>
                                <label class="d-block mb-2">
                                    <input class="form-check-input me-2" type="checkbox" name="players[]" value="<?= $escape($id) ?>">
                                    <?= $escape($name) ?>
                                </label>
                            <?php endforeach ?>
                            <button class="btn btn-outline-light btn-sm mt-2" name="operation" value="group"><?= $icon('layer-group') ?> <?= $t('Aplicar grupo') ?></button>
                        </form>
                    </details>
                <?php endif ?>
            </aside>
            <?php if ($group !== ''): ?>
                <div class="dashboard-player">
                    <section class="panel p-4 mb-4" data-selected-group="<?= $escape($group) ?>">
                        <div class="track-header mb-4">
                            <div class="artwork" aria-hidden="true">
                                <span><?= $icon('music') ?></span>
                                <img alt="" referrerpolicy="no-referrer" <?= empty($track['artwork']) ? 'hidden' : 'src="' . $escape($track['artwork']) . '"' ?>>
                            </div>
                            <div>
                                <h2 class="h6 text-body-secondary"><?= $t('Reproducción') ?></h2>
                                <p class="h2 mb-1" data-track-title><?= $escape(($track['title'] ?? '') ?: $emptyTrack) ?></p>
                                <p class="text-body-secondary mb-0" data-track-artist><?= $escape($track['artist'] ?? '') ?></p>
                            </div>
                            <button type="button" class="btn btn-outline-light ms-auto align-self-start" data-show-artwork
                                aria-label="<?= $t('Portada a pantalla completa') ?>" title="<?= $t('Portada a pantalla completa') ?>"
                                <?= empty($track['artwork']) ? 'disabled' : '' ?>><?= $icon('expand') ?></button>
                        </div>
                        <form method="post" action="/command" class="track-progress mb-4" data-sonos-command data-seek
                            data-track-status="<?= $escape(json_encode($track, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) ?>"
                            <?= empty($track['duration']) || !isset($track['position']) ? 'hidden' : '' ?>>
                            <?php $hidden(); ?>
                            <input type="hidden" name="trackKey" value="<?= $escape($track['trackKey'] ?? '') ?>">
                            <label class="visually-hidden" for="track-position"><?= $t('Posición de reproducción') ?></label>
                            <input class="form-range" id="track-position" type="range" name="position" min="0"
                                max="<?= $escape(max(0, ($track['duration'] ?? 0) - 1)) ?>"
                                value="<?= $escape($track['position'] ?? 0) ?>" <?= empty($track['actions']['canSeek']) ? 'disabled' : '' ?>>
                            <div class="d-flex justify-content-between"><output for="track-position">0:00</output><span data-track-duration></span></div>
                        </form>
                        <div class="playback-controls">
                        <form method="post" action="/command" data-sonos-command>
                            <?php $hidden(); ?>
                            <button class="btn btn-outline-light playback-mode-icon" name="operation" value="skipToPreviousTrack"
                                aria-label="<?= $t('Anterior') ?>" title="<?= $t('Anterior') ?>"><?= $icon('backward-step') ?></button>
                            <button class="btn btn-outline-light playback-mode-icon" name="operation" value="play" data-transport-state="playing"
                                aria-label="<?= $t('Reproducir') ?>" title="<?= $t('Reproducir') ?>"
                                aria-pressed="<?= ($track['state'] ?? '') === 'playing' ? 'true' : 'false' ?>"><?= $icon('play') ?></button>
                            <button class="btn btn-outline-light playback-mode-icon" name="operation" value="pause" data-transport-state="paused"
                                aria-label="<?= $t('Pausar') ?>" title="<?= $t('Pausar') ?>"
                                aria-pressed="<?= ($track['state'] ?? '') === 'paused' ? 'true' : 'false' ?>"><?= $icon('pause') ?></button>
                            <button class="btn btn-outline-light playback-mode-icon" name="operation" value="skipToNextTrack"
                                aria-label="<?= $t('Siguiente') ?>" title="<?= $t('Siguiente') ?>"><?= $icon('forward-step') ?></button>
                        </form>
                        <div class="playback-modes">
                            <?php foreach ($modeControls as $mode => [$label, $modeIcon, $capability]): ?>
                                <?php $enabled = !empty($track['modes'][$mode]); ?>
                                <form method="post" action="/command" data-sonos-command data-play-mode="<?= $escape($mode) ?>"
                                    data-capability="<?= $escape($capability) ?>" title="<?= $t($label) ?>">
                                    <?php $hidden(); ?>
                                    <input type="hidden" name="mode" value="<?= $escape($mode) ?>">
                                    <input type="hidden" name="enabled" value="<?= $enabled ? '0' : '1' ?>">
                                    <button class="btn btn-outline-light playback-mode-icon" name="operation" value="playMode"
                                        aria-label="<?= $t($label) ?>"
                                        aria-pressed="<?= $enabled ? 'true' : 'false' ?>"
                                        <?= empty($track['actions'][$capability]) ? 'disabled' : '' ?>><?= $icon($modeIcon) ?></button>
                                </form>
                            <?php endforeach ?>
                        </div>
                        </div>
                        <div class="up-next" data-up-next data-empty-next="<?= $t('Sonos no indica la siguiente pista.') ?>">
                            <h3 class="h6 mb-0 text-body-secondary"><?= $t('A continuación') ?></h3>
                            <div>
                                <span data-next-title><?= $escape(($track['next']['title'] ?? '') ?: $translator->translate('Sonos no indica la siguiente pista.')) ?></span>
                                <small class="text-body-secondary" data-next-artist><?= $escape($track['next']['artist'] ?? '') ?></small>
                            </div>
                        </div>
                    </section>
                    <section class="panel p-4" data-favorites-panel>
                        <h2 class="h4 mb-3"><?= $t('Favoritos de Sonos') ?></h2>
                        <?php if ($visibleFavorites): ?>
                            <form method="post" action="/command" data-sonos-command>
                                <?php $hidden(); ?>
                                <div class="slider-controls">
                                    <button class="btn btn-outline-light" type="button" data-scroll="-1" aria-label="<?= $t('Anterior') ?>" hidden><?= $icon('chevron-left') ?></button>
                                    <div class="slide-strip" role="group" aria-label="<?= $t('Favoritos de Sonos') ?>">
                                        <?php foreach ($visibleFavorites as $index => $item): ?>
                                            <?php $favoriteArt = \App\NowPlaying::artwork($item['images'][0]['url'] ?? $item['imageUrl'] ?? ''); ?>
                                            <label class="slide-choice">
                                                <input type="radio" name="favorite" value="<?= $escape($item['id']) ?>" <?= $index === array_key_first($visibleFavorites) ? 'checked' : '' ?>>
                                                <span class="slide-option favorite-card">
                                                    <span class="favorite-cover">
                                                        <?= $icon('star') ?>
                                                        <?php if ($favoriteArt): ?><img src="<?= $escape($favoriteArt) ?>" loading="lazy" referrerpolicy="no-referrer" alt=""><?php endif ?>
                                                    </span>
                                                    <strong><?= $escape($item['name'] ?? $translator->translate('Favorito')) ?></strong>
                                                    <?php if (!empty($item['service']['name'])): ?><small><?= $escape($item['service']['name']) ?></small><?php endif ?>
                                                    <?php if (!empty($item['description'])): ?><small><?= $escape($item['description']) ?></small><?php endif ?>
                                                </span>
                                            </label>
                                        <?php endforeach ?>
                                    </div>
                                    <button class="btn btn-outline-light" type="button" data-scroll="1" aria-label="<?= $t('Siguiente') ?>" hidden><?= $icon('chevron-right') ?></button>
                                </div>
                                <button class="btn btn-primary mt-3" name="operation" value="favorite"><?= $icon('play') ?> <?= $t('Reproducir favorito') ?></button>
                                <button class="btn btn-outline-light mt-3" name="operation" value="hideFavorite"><?= $icon('eye-slash') ?> <?= $t('Ocultar favorito') ?></button>
                            </form>
                        <?php elseif (!$favorites): ?>
                            <p class="text-body-secondary mb-0"><?= $t('Guarda una canción, álbum o lista de Apple Music como favorito en Sonos para reproducirlo desde aquí.') ?></p>
                        <?php endif ?>
                        <?php if ($mutedFavorites): ?>
                            <details class="mt-3" data-hidden-favorites>
                                <summary><?= $t('Favoritos ocultos') ?> (<?= count($mutedFavorites) ?>)</summary>
                                <?php foreach ($mutedFavorites as $item): ?>
                                    <form method="post" action="/command" class="d-flex align-items-center justify-content-between gap-3 mt-2" data-sonos-command>
                                        <?php $hidden(); ?>
                                        <input type="hidden" name="favorite" value="<?= $escape($item['id']) ?>">
                                        <span><?= $escape($item['name']) ?></span>
                                        <button class="btn btn-sm btn-outline-light" name="operation" value="showFavorite"><?= $icon('eye') ?> <?= $t('Mostrar') ?></button>
                                    </form>
                                <?php endforeach ?>
                            </details>
                        <?php endif ?>
                    </section>
                </div>
            <?php endif ?>
        </div>
    <?php endif ?>
</main>
<?php if ($connected): ?>
    <dialog class="artwork-full" data-artwork-dialog aria-label="<?= $t('Portada a pantalla completa') ?>">
        <img alt="" referrerpolicy="no-referrer">
    </dialog>
<?php endif ?>
<?php if ($connected && $household !== ''): ?><script src="/assets/now-playing.js?v=<?= filemtime(dirname(__DIR__, 2) . '/public/assets/now-playing.js') ?>" defer></script><?php endif ?>
<?php if ($connected): ?><script src="/assets/dashboard.js?v=<?= filemtime(dirname(__DIR__, 2) . '/public/assets/dashboard.js') ?>" defer></script><?php endif ?>
</body>
</html>
