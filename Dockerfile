FROM php:8.2-apache

# Install system deps needed to build the curl extension
RUN apt-get update \
    && apt-get install -y libcurl4-openssl-dev pkg-config \
    && rm -rf /var/lib/apt/lists/*

# Install required PHP extensions (project uses PDO/MySQL, cURL for Xentripay, mbstring)
RUN docker-php-ext-install pdo pdo_mysql mysqli curl \
    && a2enmod rewrite

# Allow .htaccess overrides (project ships its own .htaccess with rewrite rules)
RUN printf '<Directory /var/www/html/>\n\tAllowOverride All\n</Directory>\n' \
    > /etc/apache2/conf-available/ntiza-overrides.conf \
    && a2enconf ntiza-overrides

# Copy project files into the web root
COPY . /var/www/html/

# Make sure the uploads folder is writable by Apache
RUN chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 775 /var/www/html/uploads

EXPOSE 80