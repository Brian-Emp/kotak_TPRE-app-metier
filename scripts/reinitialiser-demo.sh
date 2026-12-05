#!/bin/bash
# Supprime et recrée la base, applique les migrations, charge les données de démonstration
# puis remet en place les comptes MySQL. Tout se fait avec le compte de migration.
# Option --historique : ajoute un an de ventes, comptages et clôtures (app:generer-historique).
set -euo pipefail
cd "$(dirname "$0")/.."

HISTORIQUE=non
for OPTION in "$@"; do
    case "$OPTION" in
        --historique) HISTORIQUE=oui ;;
        *) echo "Option inconnue : $OPTION (seule --historique est acceptée)." >&2; exit 1 ;;
    esac
done

BASE=$(grep -E "^MYSQL_DATABASE=" .env | tail -n 1 | cut -d= -f2-)

echo "Toutes les données de la base $BASE vont être supprimées et remplacées par les données de démonstration."
read -r -p "Continuer ? (oui/non) " REPONSE
if [ "$REPONSE" != "oui" ]; then
    echo "Abandon, rien n'a été modifié."
    exit 1
fi

scripts/console-migration.sh doctrine:database:drop --force --if-exists
scripts/console-migration.sh doctrine:database:create
scripts/console-migration.sh doctrine:migrations:migrate --no-interaction
scripts/console-migration.sh doctrine:fixtures:load --no-interaction
if [ "$HISTORIQUE" = oui ]; then
    # --no-debug : sans lui, chaque requête serait gardée en mémoire et écrite dans le journal
    scripts/console-migration.sh app:generer-historique --no-debug
fi
scripts/comptes-mysql.sh

echo "Base $BASE réinitialisée."
