#!/bin/bash
# Test de restauration : importe une sauvegarde dans la base temporaire kotak_restauration,
# compare le nombre de lignes de chaque table avec la base en service, écrit un compte rendu,
# puis supprime la base temporaire, même en cas d'erreur.
# Usage : scripts/test-restauration.sh [fichier]   (sans argument : la sauvegarde la plus récente)
set -euo pipefail
cd "$(dirname "$0")/.."

valeur() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2-; }

BASE=$(valeur MYSQL_DATABASE)
MDP_ROOT=$(valeur MYSQL_ROOT_PASSWORD)
DOSSIER=${SAUVEGARDE_DOSSIER:-$(valeur SAUVEGARDE_DOSSIER)}
TEMPORAIRE=kotak_restauration

for variable in BASE MDP_ROOT DOSSIER; do
    if [ -z "${!variable}" ]; then
        echo "Valeur manquante dans .env pour $variable (voir .env.example)." >&2
        exit 1
    fi
done

if [ $# -ge 1 ]; then
    FICHIER=$1
else
    DERNIER=$(ls -1 "$DOSSIER" 2>/dev/null | grep -E '^kotak-[0-9]{8}-[0-9]{4}\.sql\.gz$' | sort | tail -n 1 || true)
    if [ -z "$DERNIER" ]; then
        echo "Aucune sauvegarde dans $DOSSIER." >&2
        exit 1
    fi
    FICHIER="$DOSSIER/$DERNIER"
fi

if [ ! -f "$FICHIER" ]; then
    echo "Fichier introuvable : $FICHIER" >&2
    exit 1
fi

# le mot de passe root passe par l'environnement, jamais par la ligne de commande
mysql_root() {
    MYSQL_PWD="$MDP_ROOT" docker compose exec -T -e MYSQL_PWD db mysql -uroot "$@"
}

supprimer_base_temporaire() {
    mysql_root -e "DROP DATABASE IF EXISTS \`$TEMPORAIRE\`" || echo "Attention : la base $TEMPORAIRE n'a pas pu être supprimée." >&2
}
trap supprimer_base_temporaire EXIT

umask 077
COMPTE_RENDU="$DOSSIER/restauration-$(date +%Y%m%d-%H%M).txt"

# la date de la sauvegarde est dans son nom : kotak-AAAAMMJJ-HHMM.sql.gz
NOM=$(basename "$FICHIER")
if [[ "$NOM" =~ ^kotak-([0-9]{4})([0-9]{2})([0-9]{2})-([0-9]{2})([0-9]{2})\.sql\.gz$ ]]; then
    DATE_SAUVEGARDE="${BASH_REMATCH[3]}/${BASH_REMATCH[2]}/${BASH_REMATCH[1]} à ${BASH_REMATCH[4]}h${BASH_REMATCH[5]}"
else
    DATE_SAUVEGARDE="inconnue (nom de fichier non standard)"
fi

{
    echo "Test de restauration du $(date '+%d/%m/%Y à %Hh%M')"
    echo "Fichier testé : $FICHIER"
    echo "Date de la sauvegarde : $DATE_SAUVEGARDE"
    echo
} > "$COMPTE_RENDU"

echec() {
    {
        echo "Échec : $1"
        echo
        echo "Verdict global : ÉCHEC"
    } >> "$COMPTE_RENDU"
    cat "$COMPTE_RENDU"
    echo "Compte rendu : $COMPTE_RENDU"
    exit 1
}

if ! gzip -t "$FICHIER" 2>/dev/null; then
    echec "archive gzip invalide ou tronquée, import non tenté"
fi

mysql_root -e "DROP DATABASE IF EXISTS \`$TEMPORAIRE\`; CREATE DATABASE \`$TEMPORAIRE\` DEFAULT CHARACTER SET utf8mb4"

echo "Import de $NOM dans la base $TEMPORAIRE..."
if ! gzip -dc "$FICHIER" | mysql_root "$TEMPORAIRE"; then
    echec "l'import de la sauvegarde a échoué"
fi

TABLES=$(mysql_root -N -B -e "SELECT table_name FROM information_schema.tables WHERE table_schema = '$BASE' AND table_type = 'BASE TABLE' ORDER BY table_name")
RESTAUREES=$(mysql_root -N -B -e "SELECT table_name FROM information_schema.tables WHERE table_schema = '$TEMPORAIRE' AND table_type = 'BASE TABLE'")

FORMAT="%-30s %18s %18s   %s\n"
DIFFERENCES=0
{
    # printf compte les octets : le « é » de « restaurées » en prend deux, d'où l'espace en tête
    printf "%-30s %18s %s   %s\n" "Table" "Lignes en service" " Lignes restaurées" "Verdict"
    printf "$FORMAT" "-----" "-----------------" "-----------------" "-------"
} >> "$COMPTE_RENDU"

for TABLE in $TABLES; do
    EN_SERVICE=$(mysql_root -N -B -e "SELECT COUNT(*) FROM \`$BASE\`.\`$TABLE\`")
    if echo "$RESTAUREES" | grep -qx "$TABLE"; then
        RESTAUREE=$(mysql_root -N -B -e "SELECT COUNT(*) FROM \`$TEMPORAIRE\`.\`$TABLE\`")
    else
        RESTAUREE="absente"
    fi

    if [ "$EN_SERVICE" = "$RESTAUREE" ]; then
        VERDICT="identique"
    else
        VERDICT="DIFFÉRENT"
        DIFFERENCES=$((DIFFERENCES + 1))
    fi
    printf "$FORMAT" "$TABLE" "$EN_SERVICE" "$RESTAUREE" "$VERDICT" >> "$COMPTE_RENDU"
done

echo >> "$COMPTE_RENDU"
if [ "$DIFFERENCES" -eq 0 ]; then
    echo "Verdict global : RÉUSSITE, toutes les tables sont identiques." >> "$COMPTE_RENDU"
else
    echo "Verdict global : ÉCHEC, $DIFFERENCES table(s) différente(s)." >> "$COMPTE_RENDU"
fi

cat "$COMPTE_RENDU"
echo "Compte rendu : $COMPTE_RENDU"

if [ "$DIFFERENCES" -ne 0 ]; then
    exit 1
fi
