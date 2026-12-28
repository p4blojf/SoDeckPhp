# SoDeckPhp

Panel web de Sonos para ordenadores y móviles, desarrollado con Yii3, PHP 8.2 a 8.5 y Bootstrap 5.3.9. Usa el API oficial de Sonos para mostrar sistemas, habitaciones, favoritos y la pista actual, y para controlar grupos, volumen y reproducción.

Para escuchar Apple Music, vincula tu suscripción en Sonos y guarda allí un álbum, lista o canción como favorito. SoDeckPhp carga ese favorito en el grupo seleccionado. La búsqueda en el catálogo, la edición de la biblioteca de Apple Music y la gestión de la cola quedan pendientes.

[Manual de instalación](install.html)

## Desarrollo local

Composer instala Bootstrap y Font Awesome. Al ejecutar `composer install` o `composer update`, Yii publica los archivos necesarios en `public/assets/`. Para regenerarlos ejecuta `composer publish-assets`.

En el directorio principal del proyecto ejecuta `php yii serve`. Abre http://127.0.0.1:8080 y deja la terminal abierta. Pulsa Ctrl+C para detener el servidor. Usa `php yii list` para consultar los comandos disponibles.

## Primer inicio en /setup

Si faltan credenciales, el panel abre el asistente. Introduce Key, Secret y la Redirect URI registrada en Sonos. En IIS, Apache y Caddy abre el sitio por HTTPS y copia el código que se genera al abrir el asistente desde `runtime/setup-code.txt` en el servidor. El servidor integrado de PHP en localhost completa este paso automáticamente.

El asistente guarda los valores en `runtime/sonos.env` y se desactiva al completar la configuración. Conserva este archivo al actualizar o limpiar cachés. Las variables de proceso tienen prioridad, después se lee la configuración del asistente y por último el `.env` de la raíz. Para repetir la instalación, mueve `runtime/sonos.env` a una ubicación privada y comprueba que las otras fuentes no aportan ya todos los valores.

SoDeckPhp recuerda la autorización durante 30 días en el mismo navegador y la misma dirección. La cookie contiene el identificador de sesión. Los tokens de Sonos se guardan en el servidor, en `runtime/sessions/` para el servidor local de PHP y en `/var/lib/sodeckphp/sessions` para el ejemplo de PHP-FPM. Cerrar sesión elimina la autorización guardada.

Instala Composer y PHP con cURL, mbstring y OpenSSL, y ejecuta:

```sh
composer install
php yii serve
```

Abre http://127.0.0.1:8080. El asistente se abre si faltan credenciales. Para autorizar desde la dirección local, usa el retorno de GitHub Pages descrito abajo. Si registras un callback HTTPS que apunta directamente a SoDeckPhp, inicia la conexión desde ese mismo origen HTTPS.

Con el retorno de GitHub Pages, abre SoDeckPhp desde `http://127.0.0.1:8080`, configura `SONOS_LOCAL_IP=127.0.0.1:8080` y registra exactamente `https://p4blojf.github.io/SoDeckPhp/` como Redirect URI en Sonos. Ese mismo valor va en `SONOS_REDIRECT_URI`. En GitHub, selecciona **Settings → Pages → GitHub Actions**. El flujo `.github/workflows/pages.yml` publica únicamente `public/oauth-relay.html` como `index.html`. SoDeckPhp incluye el destino local dentro de `state` para que GitHub Pages pueda devolver el navegador a la instancia que inició la conexión. Inicia el flujo desde SoDeckPhp.

## Servidor web (ejemplo para Debian y derivados)

El despliegue de ejemplo usa Caddy, PHP-FPM y una cuenta Linux de servicio sin acceso interactivo. Ejecuta los pasos desde una cuenta SSH existente con permisos de administración. Si ya hay un servidor web en los puertos 80/443, usa su configuración HTTPS y adapta el propietario de `/run/php/sodeckphp.sock` a su usuario.

```sh
sudo apt update
sudo apt install php-cli php-fpm php-curl php-mbstring composer unzip caddy
getent passwd sodeckphp >/dev/null || sudo useradd --system --user-group --home-dir /var/lib/sodeckphp --shell /usr/sbin/nologin sodeckphp
sudo install -d -o sodeckphp -g sodeckphp -m 0700 /var/lib/sodeckphp/sessions
```

Copia este proyecto a `/srv/sodeckphp` como tu usuario de despliegue y ejecuta allí `composer install --no-dev --no-interaction --optimize-autoloader`. El usuario `sodeckphp` necesita lectura del código y escritura en `runtime/`; el usuario `caddy` necesita lectura de `public/` y acceso de recorrido a sus directorios padre.

1. Publica únicamente `public/` y concede escritura en `runtime/` al usuario de PHP. Restringe el acceso al panel a usuarios autorizados. Configura el servidor para enviar las rutas de la app a `public/index.php`.
2. Usa un dominio públicamente enrutable con HTTPS, o un túnel HTTPS con ese dominio, según los requisitos de Sonos. Registra en **Redirect URI** la URL exacta del panel seguida de `/oauth/callback` y pon la misma URL en el asistente. **Event Callback URL** puede quedar vacío.
3. Abre `/setup` por HTTPS, guarda la configuración, pulsa **Conectar con Sonos** y autoriza tu cuenta. Selecciona un grupo y prueba un favorito guardado de Apple Music.

[Autorización de Sonos](https://docs.sonos.com/docs/authorize) · [API de favoritos](https://docs.sonos.com/reference/favorites-loadfavorite-groupid)
