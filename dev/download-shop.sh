#!/bin/sh
set -eu
mkdir -p .local
archive=.local/prestashop.zip
if [ ! -s "$archive" ]; then
  curl -fsSL --retry 2 --max-time 300 https://api.prestashop-project.org/assets/prestashop-classic/9.2.0-6.0/prestashop.zip -o "$archive.part"
  mv "$archive.part" "$archive"
fi
digest=81e1719181c4ebe29d54c7e914bc571f1883dd4cfd216f5b28bd30af5757105f
if command -v sha256sum >/dev/null; then
  echo "$digest  $archive" | sha256sum -c -
else
  echo "$digest  $archive" | shasum -a 256 -c -
fi
unzip -p "$archive" prestashop.zip > .local/core.zip
unzip -qo .local/core.zip -d "${1:-.local/shop}"
