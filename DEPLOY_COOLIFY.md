# Despliegue en Coolify

ITFlow con overlay en español (`i18n/`) sobre Docker Compose: `web` (PHP 8.2 + Apache),
`db` (MariaDB 10.11) y `cron` (el dispatcher de ITFlow, una vez por minuto).

## 1. Recurso

En Coolify: **New → Docker Compose**, apuntando a este repositorio
(`BerCharMo/itsisas`, rama `master`). El `docker-compose.yml` de la raíz levanta
los tres servicios; no hace falta tocar el Dockerfile.

## 2. Variables de entorno

Todas tienen valor por defecto, pero en producción conviene fijarlas
(**Environment Variables** de la aplicación):

| Variable | Local (default) | Producción |
|---|---|---|
| `DB_ROOT_PASSWORD` | `root_pass` | contraseña propia |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `itsisas` / `itsisas_user` / `itsisas_pass` | credenciales propias |
| `WEB_PORT` | `8888` | libre en el VPS; el proxy de Coolify entra al contenedor por `8080` |
| `ITFLOW_I18N` | `es` | `es` para el portal en español, vacío para desactivarlo |

Ver `.env.example`.

## 3. Dominio y HTTPS

En la aplicación de Coolify: **Ports Exposed → 8080**, dominio en **Domains**
con HTTPS (Let's Encrypt lo gestiona el proxy inverso de Coolify).

Eso deja `$config_https_only = TRUE` — el valor que el asistente escribe y el
que ITFlow exige en producción. **No lo pongas en FALSE**: sin él, las cookies
de sesión salen sin `secure` y cualquier alguien podría secuestrar un inicio de
sesión por HTTP. El puerto `WEB_PORT` sigue siendo HTTP a secas; por eso el
login se niega a usarlo.

## 4. Asistente de instalación

1. Abrí `https://tu-dominio/` → redirige a `/setup`.
2. *Database*: host `db`, y el resto con las variables de arriba.
3. Terminá cuenta de admin, empresa y región.
4. Al terminar, el asistente deja `config.php` en la raíz (ignorado por git).

`config.php` vive en el checkout que Coolify clona, así que sobrevive a los
redeployments. `uploads/` también.

El contenedor arranca como root (Coolify clona como root) y el entrypoint deja
`/var/www/html` y `uploads/` en uid 1000, que es como corren los workers de
Apache: si no, el asistente no podría escribir `config.php` y fallaría el check
*ITFlow's folder can be written to*.

## 5. Cron

El servicio `cron` corre `php cron/cron.php` cada minuto: cola de correos, SLA,
facturación nocturna, backups, refresco de dominios y certificados. Sin él la
aplicación parece andar pero nada de eso pasa. Comprobalo en
**Admin → Maintenance → Cron**: los jobs deben decir que corrieron hace un minuto.

## 6. Actualizar ITFlow

`Admin → Maintenance → Update` (lo toma cron en el minuto siguiente) o
`git pull` a mano. El updater hace `git reset --hard origin/master`, que borra
los dos hooks de i18n; el contenedor los vuelve a escribir solo al arrancar
(`i18n/apply_patches.php`, con `flock` para que web y cron no pisen el mismo
archivo a la vez).

## 7. Cambiar textos en español

Editá `i18n/es.json` (claves exactas, reglas prefijo o patrones con
`{{variable}}`) y redeploy: con el volumen montado, no hace falta reconstruir
la imagen. `i18n/es.json` y `i18n/translator.php` van en el repositorio y en la
imagen, así que el overlay funciona aunque se desmonte el volumen.

# Despliegue local

```bash
docker compose up -d --build     # http://localhost:8888
docker compose logs -f web
docker compose down              # la base queda en el volumen
docker compose down -v           # y borra la base
```

Cuenta de prueba del portal creada para verificar la traducción:
`portaltest@example.com` / `Test1234!` (borrarla en producción).
