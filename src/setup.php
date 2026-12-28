<?php

declare(strict_types=1);

use App\Sonos;

header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Referrer-Policy: no-referrer');

$host = $_SERVER['HTTP_HOST'] ?? '';
$local = PHP_SAPI === 'cli-server'
    && in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true)
    && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:[0-9]+)?$/iD', $host);
$secure = $local || in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true);
$dir = dirname(__DIR__) . '/runtime';
$codePath = $dir . ($local ? '/setup-local.txt' : '/setup-code.txt');
$path = $dir . '/sonos.env';
$values = Sonos::settings();
$error = '';
$ready = false;
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fixed = static fn(string $key): bool => (bool) getenv($key);
$defaultUri = $local ? Sonos::RELAY : "https://$host/oauth/callback";

function saveSonosFile(string $path, string $contents): void
{
    $temp = $path . '.' . bin2hex(random_bytes(12));
    try {
        if (@file_put_contents($temp, $contents) !== strlen($contents)
            || !@rename($temp, $path)) {
            throw new RuntimeException();
        }
    } finally {
        if (is_file($temp)) {
            @unlink($temp);
        }
    }
}

$mask = umask(0077);
$lock = null;
try {
    if (!$secure) {
        throw new InvalidArgumentException('Abre /setup mediante HTTPS. Comprueba que PHP recibe HTTPS=on del servidor.');
    }
    $lock = @fopen($dir . '/setup.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException();
    }
    clearstatcache();
    if (is_file($path) && Dotenv\Dotenv::parse(file_get_contents($path)) !== $runtimeSettings) {
        header('Location: /setup', true, 303);
        return;
    }
    $code = @file_get_contents($codePath);
    if (!$code || !preg_match('/^[a-f0-9]{32}$/D', $code)) {
        $code = bin2hex(random_bytes(16));
        saveSonosFile($codePath, $code);
    }
    $ready = true;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['code'] ?? null) || !hash_equals($code, trim($_POST['code']))) {
            throw new InvalidArgumentException('Código incorrecto. Comprueba el archivo del servidor o vuelve a cargar la página.');
        }
        $contents = '';
        foreach (Sonos::SETTINGS as $key) {
            if ($fixed($key)) {
                continue;
            }
            $input = $_POST[$key] ?? '';
            if (!is_string($input) || strlen($input) > 2048 || preg_match('/[\x00-\x1f\x7f]/', $input)) {
                throw new InvalidArgumentException('Revisa la longitud y los saltos de línea de los campos.');
            }
            $value = trim($input);
            if ($value === '' && $key === 'SONOS_CLIENT_SECRET') {
                $value = $values[$key];
            }
            $values[$key] = $value;
            if ($value !== '') {
                $contents .= $key . '="' . addcslashes($value, "\\\"\$") . "\"\n";
            }
        }
        if (!Sonos::validSettings($values)) {
            throw new InvalidArgumentException('Comprueba la Key, el Secret, la URL HTTPS y el destino local. Si un valor está fijado por el servidor, corrígelo allí.');
        }
        foreach (Dotenv\Dotenv::parse($contents) as $key => $value) {
            if ($values[$key] !== $value) {
                throw new InvalidArgumentException('No se pudo conservar el valor de ' . $key . '.');
            }
        }
        saveSonosFile($path, $contents);
        @unlink($codePath);
        header('Location: /', true, 303);
        return;
    }
} catch (InvalidArgumentException $exception) {
    $error = $exception->getMessage();
} catch (Throwable) {
    $ready = false;
    $error = 'PHP necesita leer y escribir en runtime/. Revisa los permisos, el espacio disponible y vuelve a cargar.';
} finally {
    if (is_resource($lock)) {
        fclose($lock);
    }
    umask($mask);
}
?>
<!doctype html>
<html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Configurar SoDeckPhp</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#101416;color:#eef3f4;font:16px/1.5 system-ui}
main{max-width:680px;margin:auto;padding:40px 20px}h1{line-height:1.12;letter-spacing:-.04em}
a,b,summary{color:#8ce5c7}form,details{background:#1b2226;border:1px solid #354046;border-radius:16px;padding:20px;margin:12px 0}
input,select,button{display:block;width:100%;padding:12px;border:1px solid #526067;background:#101416;color:inherit;font:inherit;border-radius:9px;margin:6px 0 18px}
button{background:#8ce5c7;color:#10241d;font-weight:bold;margin:0}summary,button{cursor:pointer}
small,p{color:#c3ced1}code{overflow-wrap:anywhere}aside{background:#562c27;padding:16px;border-radius:10px}
</style>
<main>
<b>SoDeckPhp</b>
<h1>Configura tu conexión con Sonos</h1>
<p>Crea una integración en el <a href="https://developer.sonos.com/" target="_blank" rel="noopener">portal de Sonos</a>. Genera una Key y registra la dirección de retorno exactamente como aparece en el campo Redirect URI.</p>
<?php if ($error): ?><aside role="alert"><?= $escape($error) ?></aside><?php endif ?>
<?php if ($ready): ?>
<form method="post" action="/setup" autocomplete="off">
<?php if ($local): ?>
<input type="hidden" name="code" value="<?= $code ?>">
<?php else: ?>
<label>Código de instalación <small> · Abre runtime/setup-code.txt en el servidor</small>
<input name="code" required autocomplete="off"></label>
<?php endif ?>
<?php foreach (array_combine(Sonos::SETTINGS, ['Key · Client ID', 'Secret · Client Secret', 'Redirect URI', 'Destino del retorno local']) as $key => $label): ?>
<label><?= $label ?>
<?php if ($fixed($key)): ?>
<p>Definido por el servidor o config.json.</p>
<?php elseif ($key === 'SONOS_CLIENT_SECRET'): ?>
<input type="password" name="<?= $key ?>" autocomplete="new-password" <?= $values[$key] === '' ? 'required' : 'placeholder="Deja en blanco para conservar el secreto"' ?>>
<?php elseif ($key === 'SONOS_LOCAL_IP'): ?>
<small> · Solo para GitHub Pages</small>
<input name="<?= $key ?>" value="<?= $escape($values[$key]) ?>" placeholder="127.0.0.1:8080">
<small>IPv4 o IPv6 entre corchetes, con puerto opcional. Ejemplos: 10.0.0.5:8080 o [::1]:8080.</small>
<?php else: ?>
<input required name="<?= $key ?>" type="<?= $key === 'SONOS_REDIRECT_URI' ? 'url' : 'text' ?>" value="<?= $escape($values[$key] ?: ($key === 'SONOS_REDIRECT_URI' ? $defaultUri : '')) ?>">
<?php endif ?>
</label>
<?php endforeach ?>
<p>Con dominio propio usa <code>https://tu-dominio/oauth/callback</code>. Para el servidor local en el puerto 8080 usa <code><?= Sonos::RELAY ?></code> y el destino 127.0.0.1:8080.</p>
<p>Se guardará en <code>runtime/sonos.env</code>. Después pulsa «Conectar con Sonos» para autorizar el acceso.</p>
<button>Guardar y abrir SoDeckPhp</button>
</form>
<?php endif ?>
<h2>Preparar el servidor</h2>
<p>Ejecuta <code>composer install --no-dev</code> en la raíz. Publica solo <code>public/</code> en la raíz del dominio. Activa HTTPS y permite que PHP escriba en <code>runtime/</code>. Protege el panel con control de acceso.</p>

<details><summary>Apache</summary><p>Activa PHP y mod_dir. En el VirtualHost HTTPS define DocumentRoot /srv/sodeckphp/public. En su bloque Directory añade Require all granted, DirectoryIndex index.php y FallbackResource /index.php en líneas separadas. Da escritura en runtime al usuario PHP, valida con apachectl configtest y recarga Apache.</p></details>

</main></html>
