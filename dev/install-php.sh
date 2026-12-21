#!/bin/sh
set -eu
apk add --no-cache php84 php84-bcmath php84-ctype php84-curl php84-dom php84-fileinfo \
  php84-gd php84-iconv php84-intl php84-mbstring php84-openssl php84-pdo_mysql \
  php84-pdo_sqlite php84-pecl-pcov php84-phar php84-session php84-simplexml \
  php84-sodium php84-tokenizer php84-xml php84-xmlreader php84-xmlwriter php84-zip \
  php84-zlib poppler-utils poppler-data
ln -sf /usr/bin/php84 /usr/local/bin/php
printf 'memory_limit=512M\nmax_input_vars=5000\npcov.enabled=0\n' > /etc/php84/conf.d/99-shop.ini
