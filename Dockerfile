FROM php:8.3-apache

# Install system dependencies and PHP extensions required by SHOPAGG CMS
# (sqlite3, mbstring, fileinfo, curl, openssl are bundled in the base image)
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd zip opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# PHP runtime defaults tuned for media uploads & theme/plugin packages
RUN { \
        echo "upload_max_filesize = 32M"; \
        echo "post_max_size = 36M"; \
        echo "memory_limit = 256M"; \
        echo "max_execution_time = 120"; \
        echo "expose_php = Off"; \
    } > /usr/local/etc/php/conf.d/shopagg.ini

# Apache VirtualHost with built-in routing and security rules
# (.htaccess is gitignored, so rules are baked into Apache config directly)
RUN cat <<'EOF' > /etc/apache2/sites-available/000-default.conf
<VirtualHost *:80>
    DocumentRoot /var/www/html

    <Directory /var/www/html>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted

        CGIPassAuth On

        RewriteEngine On
        RewriteBase /

        # Block sensitive directories and files
        RewriteRule ^storage/ - [F,L]
        RewriteRule ^\.git/ - [F,L]
        RewriteRule \.(db|sqlite|sqlite3|env|log|ini|sh|bash)$ - [F,L]

        # Serve existing files and directories directly
        RewriteCond %{REQUEST_FILENAME} -f [OR]
        RewriteCond %{REQUEST_FILENAME} -d
        RewriteRule ^ - [L]

        # Route all other requests to front controller
        RewriteRule ^ index.php [L]
    </Directory>

    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>

    <FilesMatch "\.(db|sqlite|sqlite3|env|log|ini|sh|bash)$">
        Require all denied
    </FilesMatch>

    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"

    ErrorLog ${APACHE_LOG_DIR}/error.log
    CustomLog ${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
EOF

WORKDIR /var/www/html

COPY . /var/www/html

# Ensure writable runtime directories exist even when mounted as fresh volumes
RUN mkdir -p /var/www/html/storage /var/www/html/uploads /var/www/html/uploads/logs /var/www/html/assets/plugins \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/uploads /var/www/html/themes /var/www/html/assets/plugins

# Lightweight entrypoint to fix volume permissions on startup before launching Apache
RUN cat <<'EOF' > /usr/local/bin/shopagg-entrypoint.sh
#!/bin/sh
set -e
mkdir -p /var/www/html/storage /var/www/html/uploads /var/www/html/uploads/logs /var/www/html/assets/plugins
chown -R www-data:www-data /var/www/html/storage /var/www/html/uploads /var/www/html/themes /var/www/html/assets/plugins
exec apache2-foreground
EOF
RUN chmod +x /usr/local/bin/shopagg-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/shopagg-entrypoint.sh"]
