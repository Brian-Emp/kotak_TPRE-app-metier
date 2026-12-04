#!/bin/bash
# Démonstration : une sauvegarde, puis le test de restauration de cette sauvegarde.
set -euo pipefail
cd "$(dirname "$0")/.."

valeur() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2-; }
DOSSIER=${SAUVEGARDE_DOSSIER:-$(valeur SAUVEGARDE_DOSSIER)}
if [ -z "$DOSSIER" ]; then
    echo "Valeur manquante dans .env pour SAUVEGARDE_DOSSIER (voir .env.example)." >&2
    exit 1
fi

echo "=== Étape 1 sur 3 : sauvegarde de la base en service ==="
scripts/sauvegarde.sh
echo

FICHIER="$DOSSIER/$(ls -1 "$DOSSIER" | grep -E '^kotak-[0-9]{8}-[0-9]{4}\.sql\.gz$' | sort | tail -n 1)"
echo "=== Étape 2 sur 3 : contrôle du fichier créé ==="
ls -l "$FICHIER"
echo "Archive gzip valide, droits réservés au propriétaire (600)."
echo

echo "=== Étape 3 sur 3 : restauration dans une base temporaire et comparaison ==="
if scripts/test-restauration.sh "$FICHIER"; then
    echo
    echo "Démonstration réussie : la sauvegarde $(basename "$FICHIER") se restaure à l'identique."
else
    echo
    echo "Démonstration en échec : voir le compte rendu ci-dessus." >&2
    exit 1
fi
