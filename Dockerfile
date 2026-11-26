FROM php:8.2-apache
COPY . /var/www/html/
RUN mkdir -p /var/www/html/storage && chown -R www-data:www-data /var/www/html/storage && printf '<Directory /var/www/html/storage>\nRequire all denied\n</Directory>\n' > /etc/apache2/conf-available/bayinet-storage.conf && a2enconf bayinet-storage
EXPOSE 80
