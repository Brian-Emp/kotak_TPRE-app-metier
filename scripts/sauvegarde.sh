#!/bin/bash
# Sauvegarde de la base avec le compte kotak_sauvegarde (lecture seule).
# Crée kotak-AAAAMMJJ-HHMM.sql.gz dans SAUVEGARDE_DOSSIER, vérifie le fichier,
# garde les 7 sauvegardes les plus récentes et note le résultat dans sauvegardes.log.
set -euo pipefail
cd "$(dirname "$0")/.."

valeur() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2-; }

BASE=$(valeur MYSQL_DATABASE)
UTILISATEUR=$(valeur MYSQL_BACKUP_USER)
MOT_DE_PASSE=$(valeur MYSQL_BACKUP_PASSWORD)
# le dossier peut aussi être donné par l'environnement
DOSSIER=${SAUVEGARDE_DOSSIER:-$(valeur SAUVEGARDE_DOSSIER)}

for variable in BASE UTILISATEUR MOT_DE_PASSE DOSSIER; do
    if [ -z "${!variable}" ]; then
        echo "Valeur manquante dans .env pour $variable (voir .env.example)." >&2
        exit 1
    fi
done

CONSERVER=7
umask 077
mkdir -p "$DOSSIER"
chmod 700 "$DOSSIER"

NOM="kotak-$(date +%Y%m%d-%H%M).sql.gz"
FICHIER="$DOSSIER/$NOM"
# écrit d'abord sous un nom provisoire : un échec ne touche jamais une sauvegarde existante
PARTIEL="$FICHIER.partiel"
JOURNAL="$DOSSIER/sauvegardes.log"

noter() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') $1" >> "$JOURNAL"
    chmod 600 "$JOURNAL"
}

echec() {
    rm -f "$PARTIEL"
    noter "ÉCHEC $NOM : $1"
    echo "Échec de la sauvegarde : $1" >&2
    exit 1
}

echo "Sauvegarde de la base $BASE dans $FICHIER"

# le mot de passe passe par l'environnement, jamais par la ligne de commande
if ! MYSQL_PWD="$MOT_DE_PASSE" docker compose exec -T -e MYSQL_PWD db \
    mysqldump -u"$UTILISATEUR" --single-transaction --no-tablespaces "$BASE" | gzip > "$PARTIEL"; then
    echec "mysqldump ou gzip a échoué"
fi
chmod 600 "$PARTIEL"

if [ ! -s "$PARTIEL" ]; then
    echec "fichier vide"
fi
if ! gzip -t "$PARTIEL"; then
    echec "archive gzip invalide"
fi
# mysqldump termine toujours par cette ligne : sans elle, le contenu est incomplet
if ! gzip -dc "$PARTIEL" | tail -n 1 | grep -q "Dump completed"; then
    echec "contenu incomplet (fin du dump absente)"
fi
mv "$PARTIEL" "$FICHIER"

TAILLE=$(du -h "$FICHIER" | cut -f1)
noter "SUCCÈS $NOM ($TAILLE)"
echo "Sauvegarde réussie : $NOM ($TAILLE)"

# rétention : les noms contiennent la date, le tri alphabétique est donc chronologique
ls -1 "$DOSSIER" | grep -E '^kotak-[0-9]{8}-[0-9]{4}\.sql\.gz$' | sort -r | tail -n +$((CONSERVER + 1)) | while read -r ANCIEN; do
    rm -f "$DOSSIER/$ANCIEN"
    noter "SUPPRESSION $ANCIEN (rétention de $CONSERVER sauvegardes)"
    echo "Ancienne sauvegarde supprimée : $ANCIEN"
done
