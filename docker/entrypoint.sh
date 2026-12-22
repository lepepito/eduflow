#!/bin/sh
# Prépare Laravel avec la configuration de ce conteneur, puis lance son rôle.
set -e
php artisan package:discover --ansi
php artisan optimize
exec "$@"
