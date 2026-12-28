<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

final class FavoritePreferences
{
    public function hidden(string $household): array
    {
        $file = $this->file($household);
        if (!is_file($file)) {
            return [];
        }
        $data = file_get_contents($file);
        $ids = $data === false ? null : json_decode($data, true);
        if (!is_array($ids)) {
            throw new RuntimeException('No se pudieron leer las preferencias de favoritos.');
        }
        return array_values(array_filter($ids, 'is_string'));
    }

    public function setHidden(string $household, string $id, bool $hidden): void
    {
        $file = $this->file($household);
        $lock = @fopen($file . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('No se pudieron guardar las preferencias de favoritos.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('No se pudieron guardar las preferencias de favoritos.');
            }
            $ids = array_values(array_diff($this->hidden($household), [$id]));
            if ($hidden) {
                $ids[] = $id;
            }
            $temporary = $file . '.tmp';
            $json = json_encode($ids, JSON_THROW_ON_ERROR);
            if (@file_put_contents($temporary, $json) !== strlen($json) || !@rename($temporary, $file)) {
                throw new RuntimeException('No se pudieron guardar las preferencias de favoritos.');
            }
        } finally {
            fclose($lock);
        }
    }

    private function file(string $household): string
    {
        return dirname(__DIR__) . '/runtime/favorites-' . hash('sha256', $household) . '.json';
    }
}
