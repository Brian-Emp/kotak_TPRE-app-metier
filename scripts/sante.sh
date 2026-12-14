#!/bin/bash
# Supervision : appelle l'adresse /sante (application et base) et vérifie qu'une sauvegarde
# de moins de 48 h existe. Ajoute une ligne OK ou ÉCHEC à sante.log, dans le dossier des sauvegardes,
# et sort en erreur si un contrôle échoue.
set -uo pipefail
cd "$(dirname "$0")/.."

valeur() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2-; }

DOMAINE=$(valeur KOTAK_DOMAIN)
DOSSIER=${SAUVEGARDE_DOSSIER:-$(valeur SAUVEGARDE_DOSSIER)}
umask 077

# en local, le certificat de Caddy n'est pas reconnu par curl
OPTIONS=""
if [ "$DOMAINE" = "localhost" ]; then
    OPTIONS="-k"
fi

REPONSE=$(curl -s $OPTIONS --max-time 10 -w ' %{http_code}' "https://$DOMAINE/sante")
CODE=${REPONSE##* }

# 2880 minutes = 48 heures
RECENTE=$(find "$DOSSIER" -maxdepth 1 -name 'kotak-*.sql.gz' -mmin -2880 2>/dev/null | sort | tail -n 1)

ETAT=OK
DETAIL="adresse /sante : code $CODE ${REPONSE% *}"
if [ "$CODE" != "200" ]; then
    ETAT=ÉCHEC
fi
if [ -z "$RECENTE" ]; then
    ETAT=ÉCHEC
    DETAIL="$DETAIL ; aucune sauvegarde de moins de 48 h"
else
    DETAIL="$DETAIL ; dernière sauvegarde $(basename "$RECENTE")"
fi

echo "$(date '+%Y-%m-%d %H:%M:%S') $ETAT $DETAIL" | tee -a "$DOSSIER/sante.log"
[ "$ETAT" = OK ]
