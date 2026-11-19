# Modernize: PHP 8.3 + Apache, production-safe, no dev artifacts
FROM php:8.3-apache

# Set PHP to production mode: disable error display, enable log_errors
RUN sed -i 's/display_errors/Off/' /etc/php/8.3/apache2.conf && \
    sed -i 's/log_errors/On/' /etc/php/8.3/apache2.conf && \
    sed -i 's/error_reporting = E_ALL/error_reporting = E_ALL&\~E_DEPRECATED/' /etc/php/8.3/apache2.conf

# Load Apache modules: rewrite and headers for security directives
RUN a2enmod rewrite headers

# Configure headers for security
RUN { echo 'Header always set X-Content-Type-Options "nosniff"'; \
      echo 'Header always set X-Frame-Options "DENY"'; \
      echo 'Header always set Referrer-Policy "no-referrer-when-downgrade"'; \
      echo 'Header always set X-Xss-Protection "1; mode=block"'; \
    } > /etc/apache2/conf-available/security-headers.conf && \
    a2enconf security-headers.conf

# Create necessary directories and ownership
RUN mkdir -p /var/www/html/templates /var/www/html/cache && \
    chown -R www-data:www-data /var/www/html

# Copy application source (excludes vendor, .git, .cache per .dockerignore)
COPY . . 

# Install runtime dependencies
RUN composer install --no-dev --prefer-dist --no-progress --quiet

# Restrict sensitive file permissions
RUN find /var/www/html -type f -name '*.json' -exec chmod 0600 {} + && \
    find /var/www/html -type d -exec chmod 0755 {} +

# Copy custom Apache vhost if present (skip default if not needed)
RUN a2ensite 000-default

# Default command
CMD ["apache2-foreground"]