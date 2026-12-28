<?php

declare(strict_types=1);

namespace App;

use RuntimeException;
use Yiisoft\Session\SessionInterface;

final readonly class Sonos
{
    public const SESSION_LIFETIME = 30 * 24 * 60 * 60;
    private const OAUTH = 'https://api.sonos.com/login/v3/oauth';
    private const API = 'https://api.ws.sonos.com/control/api/v1';
    public const RELAY = 'https://p4blojf.github.io/SoDeckPhp/';
    private const LEGACY_RELAY = 'https://p4blojf.github.io/p-controller/';

    public function __construct(private SessionInterface $session) {}

    public const SETTINGS = ['SONOS_CLIENT_ID', 'SONOS_CLIENT_SECRET', 'SONOS_REDIRECT_URI', 'SONOS_LOCAL_IP'];

    public static function validSettings(array $values): bool
    {
        $uri = $values['SONOS_REDIRECT_URI'];
        return trim($values['SONOS_CLIENT_ID']) !== ''
            && trim($values['SONOS_CLIENT_SECRET']) !== ''
            && filter_var($uri, FILTER_VALIDATE_URL)
            && parse_url($uri, PHP_URL_SCHEME) === 'https'
            && parse_url($uri, PHP_URL_USER) === null
            && parse_url($uri, PHP_URL_FRAGMENT) === null
            && (!self::isRelay($uri) || self::validRelayTarget($values['SONOS_LOCAL_IP'] ?? ''));
    }

    private static function validRelayTarget(string $target): bool
    {
        if ($target === '') {
            return true; // Use the default loopback address.
        }
        if (!preg_match('/\A(?:([0-9.]+)|\[([a-fA-F0-9:.]+)\])(?::([1-9][0-9]{0,4}))?\z/', $target, $parts)) {
            return false;
        }
        return ($parts[3] ?? 80) <= 65535 && ($parts[1] !== ''
            ? filter_var($parts[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            : filter_var($parts[2], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false);
    }

    public static function settings(): array
    {
        $values = [];
        foreach (self::SETTINGS as $key) {
            $values[$key] = self::setting($key);
        }
        return $values;
    }

    public function configured(): bool
    {
        return self::validSettings(self::settings());
    }

    public function connected(): bool
    {
        if (!$this->session->has('sonos_token')) {
            return false;
        }
        $expires = $this->session->get('sonos_session_expires');
        if ($expires === null) {
            $this->rememberSession();
        } elseif ($expires <= time()) {
            $this->disconnect();
            return false;
        }
        return true;
    }

    public function connect(): string
    {
        if (!$this->configured()) {
            throw new RuntimeException('Falta configurar la credencial y la URL HTTPS de Sonos.');
        }

        $state = bin2hex(random_bytes(32));
        $redirect = self::setting('SONOS_REDIRECT_URI');
        if ($this->usesRelay()) {
            if (str_starts_with($redirect, self::LEGACY_RELAY)) {
                $redirect .= '?local_ip=' . strtr($this->relayTarget(), ['[' => '%5B', ']' => '%5D']);
            }
            $state .= '.local_ip=' . $this->relayTarget();
        }
        $this->session->set('sonos_state', [
            'value' => $state,
            'expires' => time() + 600,
            'redirect_uri' => $redirect,
        ]);

        return self::OAUTH . '?' . http_build_query([
            'client_id' => self::setting('SONOS_CLIENT_ID'),
            'redirect_uri' => $redirect,
            'state' => $state,
            'scope' => 'playback-control-all',
            'response_type' => 'code',
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    public function complete(array $query): void
    {
        $state = $this->session->get('sonos_state');
        if (!$this->configured() || !$state || !isset($state['redirect_uri']) || $state['expires'] < time()
            || !is_string($query['state'] ?? null) || !hash_equals($state['value'], $query['state'])
        ) {
            throw new RuntimeException('La autorización de Sonos se canceló o caducó. Vuelve a conectar.');
        }

        $this->session->remove('sonos_state');
        if (!is_string($query['code'] ?? null) || $query['code'] === '' || isset($query['error'])) {
            throw new RuntimeException('La autorización de Sonos se canceló. Vuelve a conectar.');
        }

        $this->token([
            'grant_type' => 'authorization_code',
            'code' => $query['code'],
            'redirect_uri' => $state['redirect_uri'],
        ]);
        $this->rememberSession();
    }

    private function rememberSession(): void
    {
        $this->session->set('sonos_session_expires', time() + self::SESSION_LIFETIME);
        $this->session->regenerateId();
    }

    public function disconnect(): void
    {
        $this->session->remove('sonos_token');
        $this->session->remove('sonos_session_expires');
        $this->session->remove('sonos_state');
    }

    public function api(string $path, ?array $payload = null): array
    {
        $url = self::API . $path;
        $body = $payload === null ? null : json_encode((object) $payload, JSON_THROW_ON_ERROR);
        $headers = $this->apiHeaders();
        try {
            return $this->request($url, $headers, $body);
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 401) {
                throw $error;
            }
        }

        $headers = $this->apiHeaders(forceRefresh: true);
        try {
            return $this->request($url, $headers, $body);
        } catch (RuntimeException $error) {
            if ($error->getCode() === 401) {
                $this->disconnect();
                throw new RuntimeException('Sonos rechazó la sesión renovada. Vuelve a conectar tu cuenta.', 401, $error);
            }
            throw $error;
        }
    }

    public function playbackMetadata(array $groupIds): array
    {
        return $this->readDevices($groupIds, '/groups/', '/playbackMetadata');
    }

    public function roomVolumes(array $playerIds): array
    {
        return $this->readDevices($playerIds, '/players/', '/playerVolume');
    }

    private function readDevices(array $groupIds, string $prefix, string $suffix): array
    {
        if ($groupIds === []) {
            return [];
        }
        $headers = $this->apiHeaders();
        $multi = curl_multi_init();
        $handles = [];
        $metadata = [];
        try {
            foreach ($groupIds as $id) {
                $url = self::API . $prefix . rawurlencode($id) . $suffix;
                $handles[$id] = $this->httpHandle($url, $headers, null);
                curl_multi_add_handle($multi, $handles[$id]);
            }
            do {
                $status = curl_multi_exec($multi, $running);
                if ($status === CURLM_OK && $running) {
                    if (curl_multi_select($multi, 0.25) === -1) {
                        usleep(1000);
                    }
                }
            } while ($status === CURLM_OK && $running);

            foreach ($handles as $id => $handle) {
                if (curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200) {
                    $data = json_decode((string) curl_multi_getcontent($handle), true);
                    if (is_array($data)) {
                        $metadata[$id] = $data;
                    }
                }
            }
        } finally {
            foreach ($handles as $handle) {
                curl_multi_remove_handle($multi, $handle);
            }
            curl_multi_close($multi);
        }

        return $metadata;
    }

    private function apiHeaders(bool $forceRefresh = false): array
    {
        if (!$this->configured() || !$this->connected()) {
            throw new RuntimeException('Conecta tu cuenta de Sonos.');
        }
        $token = $this->session->get('sonos_token');

        if ($forceRefresh || $token['expires_at'] <= time() + 30) {
            try {
                $token = $this->token([
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $token['refresh_token'],
                ]);
            } catch (RuntimeException $error) {
                if ($error->getCode() === 400 || $error->getCode() === 401) {
                    $this->disconnect();
                    throw new RuntimeException('Sonos rechazó la renovación de la sesión. Vuelve a conectar tu cuenta.', $error->getCode(), $error);
                }
                throw new RuntimeException('No se pudo renovar la sesión de Sonos. SoDeckPhp volverá a intentarlo.', $error->getCode(), $error);
            }
        }

        return [
            'Authorization: Bearer ' . $token['access_token'],
            'X-Sonos-Api-Key: ' . self::setting('SONOS_CLIENT_ID'),
            'Content-Type: application/json',
        ];
    }

    private function token(array $form): array
    {
        $key = self::setting('SONOS_CLIENT_ID') . ':' . self::setting('SONOS_CLIENT_SECRET');
        $data = $this->request(self::OAUTH . '/access', [
            'Authorization: Basic ' . base64_encode($key),
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query($form));

        $refresh = $data['refresh_token'] ?? $form['refresh_token'] ?? '';
        if (empty($data['access_token']) || !$refresh || empty($data['expires_in'])) {
            throw new RuntimeException('Sonos devolvió una autorización incompleta.');
        }

        $token = [
            'access_token' => $data['access_token'],
            'refresh_token' => $refresh,
            'expires_at' => time() + (int) $data['expires_in'],
        ];
        $this->session->set('sonos_token', $token);

        return $token;
    }

    private function httpHandle(string $url, array $headers, ?string $body): \CurlHandle
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [...$headers, 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
        ]);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($curl, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        return $curl;
    }

    private function request(string $url, array $headers, ?string $body): array
    {
        $curl = $this->httpHandle($url, $headers, $body);
        $result = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        if ($result === false) {
            throw new RuntimeException('No se pudo contactar con Sonos.');
        }
        if ($status < 200 || $status >= 300) {
            if (str_ends_with($url, '/playback/seek')) {
                $errorCode = json_decode($result, true)['errorCode'] ?? null;
                if ($errorCode === 'ERROR_INVALID_OBJECT_ID') {
                    throw new RuntimeException('Sonos rechazó el salto para este grupo. Selecciona de nuevo la habitación.', 409);
                }
                if ($errorCode === 'ERROR_NOT_CAPABLE') {
                    throw new RuntimeException('La fuente actual no permite cambiar la posición.', 409);
                }
            }
            if ($url === self::OAUTH . '/access') {
                $oauthError = json_decode($result, true)['error'] ?? null;
                $message = match ($oauthError) {
                    'invalid_client' => 'Sonos rechazó la credencial. Comprueba el Client ID y el secreto.',
                    'invalid_grant' => 'Sonos rechazó el código de autorización. Inicia una conexión nueva desde SoDeckPhp.',
                    'invalid_request' => 'Sonos rechazó el intercambio OAuth (invalid_request). Inicia una conexión nueva desde SoDeckPhp.',
                    'redirect_uri_mismatch' => 'Sonos rechazó la URL de retorno de la autorización.',
                    default => "Sonos rechazó el intercambio OAuth (HTTP $status).",
                };
                throw new RuntimeException($message, $status);
            }
            throw new RuntimeException("Sonos rechazó la solicitud (HTTP $status).", $status);
        }
        if ($result === '') {
            return [];
        }
        $data = json_decode($result, true);
        if (!is_array($data) || isset($data['errorCode'])) {
            throw new RuntimeException('Sonos devolvió una respuesta inesperada.');
        }

        return $data;
    }

    private static function setting(string $name): string
    {
        return (string) (getenv($name) ?: ($_ENV[$name] ?? ''));
    }

    public function usesRelay(): bool
    {
        return self::isRelay(self::setting('SONOS_REDIRECT_URI'));
    }

    private static function isRelay(string $uri): bool
    {
        return in_array($uri, [
            self::RELAY, self::RELAY . 'index.html',
            self::LEGACY_RELAY, self::LEGACY_RELAY . 'index.html',
        ], true);
    }

    public function completeFromRelay(string $url): void
    {
        $parts = parse_url($url);
        $origin = ($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? '') . ($parts['path'] ?? '');
        if (!$this->usesRelay() || !self::isRelay($origin)
            || !str_starts_with($origin, str_starts_with(self::setting('SONOS_REDIRECT_URI'), self::RELAY)
                ? self::RELAY : self::LEGACY_RELAY)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || !isset($parts['query'])
        ) {
            throw new RuntimeException('Pega la URL de retorno que aparece en GitHub Pages después de autorizar SoDeckPhp.');
        }

        parse_str($parts['query'], $query);
        $this->complete($query);
    }

    private function relayTarget(): string
    {
        return self::setting('SONOS_LOCAL_IP') ?: '127.0.0.1:8080';
    }
}
