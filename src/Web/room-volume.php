<?php

declare(strict_types=1);

$roomVolume = $roomVolumes[$playerId] ?? [];
$muted = $roomVolume['muted'] ?? null;
$muteLabel = $t($muted ? 'Quitar silencio' : 'Silenciar');
$fixed = !empty($roomVolume['fixed']);
$sliderId = 'room-volume-' . $playerId;
?>
<form method="post" action="/command" class="mixer-row" data-sonos-command data-volume-action="roomVolume">
    <?php $hidden(); ?>
    <input type="hidden" name="player" value="<?= $escape($playerId) ?>">
    <input type="hidden" name="muted" value="<?= $muted ? '0' : '1' ?>">
    <div class="mixer-heading <?= !$showRoomName && !$fixed ? 'visually-hidden' : '' ?>">
        <label for="<?= $escape($sliderId) ?>" <?= !$showRoomName ? 'class="visually-hidden"' : '' ?>><?= $escape($name) ?> <span class="visually-hidden">· <?= $t('Volumen') ?></span></label>
        <?php if ($fixed): ?><small><?= $t('Volumen fijo') ?></small><?php endif ?>
    </div>
    <div class="mixer-slider">
        <input class="form-range" type="range" id="<?= $escape($sliderId) ?>" name="volume" min="0" max="100"
            value="<?= $escape($roomVolume['volume'] ?? 0) ?>" <?= $fixed || !isset($roomVolume['volume']) ? 'disabled' : '' ?>>
        <output for="<?= $escape($sliderId) ?>"><?= $escape($roomVolume['volume'] ?? '—') ?></output>
        <button class="btn mute-icon" name="operation" value="roomMute"
            aria-label="<?= $muteLabel ?>" title="<?= $muteLabel ?>" <?= $muted === null ? 'disabled' : '' ?>>
            <?= $icon($muted ? 'volume-xmark' : 'volume-high') ?>
        </button>
    </div>
</form>
