FROM mcr.microsoft.com/devcontainers/php:1-8.3-bookworm
# Imej asas ada repo Yarn yang kunci GPG-nya sudah tamat; buang supaya apt-get update tidak gagal.
RUN rm -f /etc/apt/sources.list.d/yarn.list /etc/apt/sources.list.d/yarn*.list \
 && apt-get update \
 && apt-get install -y --no-install-recommends mariadb-client \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql
