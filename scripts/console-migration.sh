#!/bin/bash
# Lance bin/console dans le conteneur php avec le compte MySQL de migration.
# Exemple : scripts/console-migration.sh doctrine:migrations:migrate --no-interaction
set -euo pipefail
cd "$(dirname "$0")/.."

valeur() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2-; }

UTILISATEUR=$(valeur MYSQL_MIGRATION_USER)
MOT_DE_PASSE=$(valeur MYSQL_MIGRATION_PASSWORD)
BASE=$(valeur MYSQL_DATABASE)

# comme dans docker-compose.yml, le mot de passe est placé tel quel dans l'URL : lettres et chiffres seulement
URL="mysql://$UTILISATEUR:$MOT_DE_PASSE@db:3306/$BASE?serverVersion=8.4.0&charset=utf8mb4"

# sans terminal (script, pipe), docker compose exec a besoin de -T
TTY=""
if [ ! -t 0 ]; then
    TTY="-T"
fi

DATABASE_URL="$URL" docker compose exec $TTY -e DATABASE_URL php bin/console "$@"
