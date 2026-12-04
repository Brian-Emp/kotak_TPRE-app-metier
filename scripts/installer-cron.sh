#!/bin/bash
# Installe deploiement/cron-kotak dans /etc/cron.d/kotak (root, droits 644), en remplaçant
# les chemins par défaut par le dossier réel du dépôt et le dossier des sauvegardes du .env.
# Crée aussi le dossier des sauvegardes pour l'utilisateur courant, en 700.
set -euo pipefail
cd "$(dirname "$0")/.."

DEPOT=$(pwd)
DOSSIER=$(grep -E "^SAUVEGARDE_DOSSIER=" .env | tail -n 1 | cut -d= -f2-)
if [ -z "$DOSSIER" ]; then
    echo "Valeur manquante dans .env pour SAUVEGARDE_DOSSIER (voir .env.example)." >&2
    exit 1
fi

sudo mkdir -p "$DOSSIER"
sudo chown "$(id -un):$(id -gn)" "$DOSSIER"
chmod 700 "$DOSSIER"

sed -e "s#/home/brian/kotak#$DEPOT#g" -e "s#/srv/kotak-sauvegardes#$DOSSIER#g" deploiement/cron-kotak \
    | sudo tee /etc/cron.d/kotak > /dev/null
sudo chown root:root /etc/cron.d/kotak
sudo chmod 644 /etc/cron.d/kotak

echo "Tâches installées dans /etc/cron.d/kotak :"
grep -v '^#' /etc/cron.d/kotak | grep -v '^$'
