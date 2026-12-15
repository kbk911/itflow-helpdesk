# Dev image for the ITFlow fork - Ubuntu 24.04, Apache + PHP 8.3 with the extensions ITFlow's README lists
FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
 && apt-get install -y --no-install-recommends apache2 libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-intl php8.3-curl php8.3-mbstring php8.3-gd php8.3-xml php8.3-zip ca-certificates git unzip cron \
 && a2enmod rewrite headers \
 && printf '<Directory /var/www/html>\n    AllowOverride All\n</Directory>\n' > /etc/apache2/conf-available/itflow.conf \
 && a2enconf itflow \
 && rm -rf /var/lib/apt/lists/* /var/www/html/index.html

COPY fork/docker/php.ini /etc/php/8.3/apache2/conf.d/90-itflow.ini
COPY fork/docker/php.ini /etc/php/8.3/cli/conf.d/90-itflow.ini
WORKDIR /var/www/html
EXPOSE 80
# The repo is mounted owned by you; Apache (www-data) has to write uploads/ - tickets' files, logos
CMD ["sh", "-c", "chown -R www-data:www-data /var/www/html/uploads && exec apachectl -D FOREGROUND"]
