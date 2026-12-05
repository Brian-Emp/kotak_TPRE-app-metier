#!/bin/bash
# Crée ou met à jour les comptes MySQL kotak_app et kotak_sauvegarde, et leurs droits table par table.
# À relancer après chaque migration : le script repart de zéro à chaque fois (idempotent).
set -euo pipefail
cd "$(dirname "$0")/.."

valeur() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2-; }

BASE=$(valeur MYSQL_DATABASE)
MDP_ROOT=$(valeur MYSQL_ROOT_PASSWORD)
APP=$(valeur MYSQL_APP_USER)
MDP_APP=$(valeur MYSQL_APP_PASSWORD)
SAUVEGARDE=$(valeur MYSQL_BACKUP_USER)
MDP_SAUVEGARDE=$(valeur MYSQL_BACKUP_PASSWORD)

for variable in BASE MDP_ROOT APP MDP_APP SAUVEGARDE MDP_SAUVEGARDE; do
    if [ -z "${!variable}" ]; then
        echo "Valeur manquante dans .env pour $variable." >&2
        exit 1
    fi
done

# le mot de passe root passe par l'environnement, jamais par la ligne de commande
mysql_root() {
    MYSQL_PWD="$MDP_ROOT" docker compose exec -T -e MYSQL_PWD db mysql -uroot "$@"
}

# double les apostrophes pour écrire une valeur dans une chaîne SQL
texte_sql() {
    printf '%s' "$1" | sed "s/'/''/g"
}

TABLES=$(mysql_root -N -B -e "SELECT table_name FROM information_schema.tables WHERE table_schema = '$BASE' AND table_type = 'BASE TABLE' ORDER BY table_name")
if [ -z "$TABLES" ]; then
    echo "Aucune table dans la base $BASE : appliquez d'abord les migrations." >&2
    exit 1
fi

{
    # compte de l'application : jamais de DELETE, journal en lecture et ajout seulement (RM-01)
    echo "CREATE USER IF NOT EXISTS '$APP'@'%' IDENTIFIED BY '$(texte_sql "$MDP_APP")';"
    echo "ALTER USER '$APP'@'%' IDENTIFIED BY '$(texte_sql "$MDP_APP")';"
    echo "REVOKE ALL PRIVILEGES, GRANT OPTION FROM '$APP'@'%';"
    for TABLE in $TABLES; do
        case "$TABLE" in
            vente|ligne_vente|mouvement_caisse|ventilation_journee|ancrage_cloture) DROITS="SELECT, INSERT" ;;
            doctrine_migration_versions) DROITS="SELECT" ;;
            *) DROITS="SELECT, INSERT, UPDATE" ;;
        esac
        echo "GRANT $DROITS ON \`$BASE\`.\`$TABLE\` TO '$APP'@'%';"
    done

    # compte de sauvegarde : lecture seule, avec ce qu'il faut à mysqldump
    echo "CREATE USER IF NOT EXISTS '$SAUVEGARDE'@'%' IDENTIFIED BY '$(texte_sql "$MDP_SAUVEGARDE")';"
    echo "ALTER USER '$SAUVEGARDE'@'%' IDENTIFIED BY '$(texte_sql "$MDP_SAUVEGARDE")';"
    echo "REVOKE ALL PRIVILEGES, GRANT OPTION FROM '$SAUVEGARDE'@'%';"
    echo "GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON \`$BASE\`.* TO '$SAUVEGARDE'@'%';"
    echo "GRANT PROCESS ON *.* TO '$SAUVEGARDE'@'%';"
} | mysql_root

echo "Droits mis à jour pour $APP ($(echo "$TABLES" | wc -l | tr -d ' ') tables) et $SAUVEGARDE."
