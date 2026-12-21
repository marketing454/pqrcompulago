# PQR Plataforma

## Configuracion local y produccion

1. Copiar `.env.example` como `.env`.
2. Reemplazar todos los valores `replace-*` y configurar un dominio HTTPS.
3. En Resend, verificar el dominio que se usara en `MAIL_FROM_EMAIL` y configurar SPF, DKIM y DMARC.
4. Arrancar la plataforma y esperar las comprobaciones de la base y del portal.

```bash
docker compose up -d --build --wait
```

El puerto web queda ligado a `127.0.0.1`. Se debe publicar mediante un proxy HTTPS con el dominio real. MySQL y phpMyAdmin no se publican en el host.

En producción configura `APP_ENV=production` y `SITE_URL` con la URL HTTPS del portal. En `TRUSTED_PROXY_IPS` indica las IP de los proxies directos, tal como las recibe PHP en `REMOTE_ADDR`, separadas por comas. El proxy debe establecer `X-Forwarded-For` con la IP del cliente que haya verificado y `X-Forwarded-Proto` con `https`. Si se accede directamente en desarrollo, deja `TRUSTED_PROXY_IPS` vacío.

`GET /health.php` devuelve `204` cuando el portal puede consultar la base. Antes de publicar, envía una solicitud de prueba con adjunto, confirma que Resend entregue el correo, consulta el radicado y verifica el acceso al panel con una cuenta operativa.

## Crear el primer administrador

La base no incluye usuarios ni contrasenas por defecto. Crear el primer administrador desde el contenedor:

```bash
docker compose exec web php /var/www/html/docker/create_admin.php --name="Administrador" --email="admin@compulago.com"
```

El script solicitara la contrasena y exige al menos 12 caracteres.
El rol inicial es `superadmin`; para crear un administrador normal desde CLI se puede usar `--role=admin`.

### Roles administrativos

- `superadmin`: acceso completo, incluida la gestion de usuarios y roles.
- `admin`: acceso operativo a dashboard, tickets, clientes, reportes y configuracion, sin gestion de usuarios/roles.
- `agent`: acceso operativo al panel sin gestion de usuarios/roles.

## Resend por SMTP

Resend usa estos valores:

```dotenv
SMTP_HOST=smtp.resend.com
SMTP_PORT=587
SMTP_USER=resend
SMTP_SECURE=tls
RESEND_API_KEY=re_...
MAIL_FROM_EMAIL=notificaciones@dominio-verificado.com
MAIL_REPLY_TO=soporte@compulago.com
```

La API key se entrega al relay como `SMTP_PASS` dentro del contenedor y nunca debe guardarse en el repositorio.

## Datos existentes

El Compose usa MySQL 8.4 LTS. Para migrar una instalación 8.0, conserva el volumen original y genera una copia lógica de la base y otra de sus adjuntos. Restaura la copia primero en un volumen 8.4 nuevo con el usuario de aplicación configurado en `DB_USER`. Verifica los conteos de usuarios, solicitudes, respuestas y adjuntos, el acceso de una cuenta existente y la descarga de un adjunto histórico si lo hay.

Después de restaurar, aplica las migraciones en orden antes de habilitar el tráfico. El siguiente comando usa Bash y debe apuntar al proyecto Compose de la base restaurada.

```bash
for migration in docker/migrations/*.sql; do
  docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE"' < "$migration" || exit 1
done
```

Para el cambio definitivo, suspende las escrituras en la instalación anterior, toma una copia final y repite la restauración verificada. Conserva la copia y el volumen original para poder volver a la instalación anterior si falla la validación, antes de admitir escrituras en la nueva base.

Si existen archivos históricos en `public/uploads`, cópialos al volumen privado y actualiza `ticket_files.file_path` para apuntar a su ubicación dentro de `UPLOAD_DIR`. Valida sus descargas antes de retirar los archivos originales.
