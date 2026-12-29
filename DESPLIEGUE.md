# Despliegue en producción

Guía para un servidor Linux con Docker (orientativo: 2 vCPU, 4 GB de RAM, 40 GB
de disco). `docker-compose.production.yaml` levanta la aplicación, PostgreSQL,
Redis, un proxy con HTTPS automático (Caddy) y las copias de seguridad.

## 1. Antes de empezar

- Un dominio cuyo registro DNS `A` apunte a la IP del servidor.
- Puertos 80 y 443 abiertos. No abras 5432, 6379 ni 8080.
- Un servicio de correo SMTP con el dominio remitente verificado (SPF y DKIM).

## 2. Publicar la imagen

En GitHub, crea una *Release* (por ejemplo `v1.0.0`). El flujo `release` publica
`ghcr.io/cyberlandec-oss/magic-blue`. Si el paquete queda privado, ejecuta
`docker login ghcr.io` en el servidor.

Sin GitHub, constrúyela en el servidor y usa `APP_IMAGE_TAG=local` en `.env`:

```bash
docker build -t ghcr.io/cyberlandec-oss/magic-blue:local .
```

## 3. Configurar y arrancar

```bash
cp .env.example.prod .env
docker run --rm --entrypoint php ghcr.io/cyberlandec-oss/magic-blue:latest artisan key:generate --show
```

Completa en `.env`: `APP_KEY`, `APP_URL`, `APP_DOMAIN`, `DB_PASSWORD` y `MAIL_*`.
Guarda `APP_KEY` en un gestor de contraseñas: cifra los tokens de las redes, y sin
ella no se pueden leer ni restaurando la copia de seguridad.

```bash
docker compose -f docker-compose.production.yaml up -d
docker compose -f docker-compose.production.yaml ps
```

Las migraciones se ejecutan solas al arrancar. **Registra tu cuenta de inmediato:
el primer usuario queda como propietario de la instancia.** Después el registro se
cierra y solo se entra por invitación.

## 4. Actualizar

Fija una versión en `.env` (`APP_IMAGE_TAG=1.0.1`) y haz antes una copia:

```bash
docker compose -f docker-compose.production.yaml exec backup sh /usr/local/bin/backup.sh once
docker compose -f docker-compose.production.yaml pull
docker compose -f docker-compose.production.yaml up -d
```

Para volver atrás, restaura la etiqueta anterior. Si la versión nueva incluía
migraciones, restaura también la copia de la base de datos.

## 5. Copias de seguridad

Cada día se guardan en `BACKUP_DIR` la base de datos (`db-*.dump`) y los archivos
subidos (`storage-*.tar.gz`), durante `BACKUP_RETENTION_DAYS` días.

**Esas copias están en el mismo servidor.** Cópialas a otro sitio a diario (rclone,
restic o las copias del proveedor). Con `FILESYSTEM_DISK=s3`, los archivos subidos
están en el bucket y no en la copia: activa el versionado del bucket.

Restaurar (reemplaza los datos actuales):

```bash
C="docker compose -f docker-compose.production.yaml"
$C stop app
$C exec -T postgres sh -c 'pg_restore --clean --if-exists --no-owner -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < backups/db-FECHA.dump
$C run --rm --no-deps -T --entrypoint tar app -xzf - -C /var/www/html/storage < backups/storage-FECHA.tar.gz
$C start app
```

Ensaya la restauración en un servidor de pruebas antes de tener clientes.

## 6. Comprobaciones antes de abrir a clientes

- [ ] `https://TU-DOMINIO/up` responde 200; vigílalo con un monitor externo.
- [ ] Llega el correo de recuperación de contraseña.
- [ ] `SENTRY_LARAVEL_DSN` y `SENTRY_FRONTEND_DSN` configurados.
- [ ] Una copia de seguridad restaurada con éxito.
- [ ] Una publicación real programada y publicada en cada red ofrecida.
- [ ] Si cobras con Stripe: `SELF_HOSTED=false`, webhook en
      `https://TU-DOMINIO/stripe/webhook`, y alta, cobro y cancelación probados.
- [ ] Términos, privacidad y datos de la empresa revisados por un abogado.

## 7. Aplicaciones en las redes sociales

Cada red exige registrar tu aplicación con tu empresa. Indica siempre
`https://TU-DOMINIO/privacidad`, `/terminos` y `/eliminar-datos`, y guarda las claves
solo en el `.env` del servidor. Los nombres de las variables están en `.env.example.prod`.

| Red | Dirección de retorno | Qué pide la red |
| --- | --- | --- |
| Facebook e Instagram | `/accounts/callback/meta` | Verificación de empresa y revisión de permisos |
| Threads | `/accounts/callback/threads` | Una segunda aplicación de Meta |
| LinkedIn | `/accounts/callback/linkedin` | Página de empresa; las páginas requieren Community Management API |
| X | `/accounts/callback/x` | Plan de pago de la API según el uso |
| Bluesky y Discord | — | Nada: funcionan sin trámites |

Empieza por Bluesky y Discord para los primeros clientes piloto. Desactiva las redes
sin aprobar en *Ajustes de la instancia → Plataformas*.

Antes de abrir, completa las variables `LEGAL_*`. Las páginas legales muestran
«Borrador» hasta que confirmes la revisión con `LEGAL_TEXTS_REVIEWED=true`.
