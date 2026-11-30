FROM php:8.2-apache

# Extensiones para MySQL
RUN docker-php-ext-install mysqli pdo pdo_mysql

# Dejar un solo MPM activo (evita "AH00534: More than one MPM loaded")
RUN a2dismod mpm_event mpm_worker || true && a2enmod mpm_prefork

# Zona horaria del contenedor
ENV TZ=America/Mexico_City

# Copiar el proyecto y dar permisos a Apache
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80

# Al arrancar:
# 0. Se vuelve a dejar solo mpm_prefork (con ";" para que un error de a2dismod no corte el arranque).
# 1. Apache escucha en el puerto que asigna Railway ($PORT, 80 por defecto).
# 2. Si el Volume de uploads esta vacio (ignorando lost+found), se copian las imagenes de uploads_seed/.
# 3. Se aseguran las subcarpetas y se dan permisos a www-data (el Volume monta como root).
CMD a2dismod mpm_event mpm_worker 2>/dev/null; a2enmod mpm_prefork; \
    PORT="${PORT:-80}" \
    && sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf \
    && sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf \
    && mkdir -p /var/www/html/uploads \
    && if [ -z "$(ls -A /var/www/html/uploads | grep -v '^lost+found$')" ]; then \
         echo "uploads vacio: copiando uploads_seed"; \
         cp -r /var/www/html/uploads_seed/. /var/www/html/uploads/; \
       fi \
    && mkdir -p /var/www/html/uploads/platillos /var/www/html/uploads/ingredientes \
    && chown -R www-data:www-data /var/www/html/uploads \
    && exec apache2-foreground
