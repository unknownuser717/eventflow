#!/bin/sh
# Prépare l'API au démarrage du conteneur, pour que `docker compose up` suffise sur un clone propre.
set -e

# (Ré)installe les dépendances au premier démarrage ou quand composer.lock a changé (git pull...)
if ! cmp -s composer.lock vendor/.installed-lock; then
    echo ">> composer install (patience au premier démarrage...)"
    composer install --prefer-dist --no-progress --no-interaction
    cp composer.lock vendor/.installed-lock
fi

# Le worker (SKIP_SETUP=1) démarre après l'api : il n'a rien à préparer.
if [ "${SKIP_SETUP:-0}" != "1" ]; then
    php bin/console lexik:jwt:generate-keypair --skip-if-exists

    echo ">> attente de la base de données..."
    tries=0
    until php bin/console dbal:run-sql -q "SELECT 1" >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            echo "!! base injoignable après 60 s" >&2
            php bin/console dbal:run-sql "SELECT 1"
            exit 1
        fi
        sleep 1
    done

    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    php bin/console messenger:setup-transports --no-interaction
    php bin/console app:seed
fi

exec "$@"
