# Déploiement de Kotak

## Cible

| Élément | Valeur |
|---|---|
| Machine | Machine virtuelle Azure, Ubuntu 24.04 LTS |
| Adresse du site | `https://kotak.koroo.app` |
| Utilisateur de la VM | `brian`, avec `sudo` |
| Dépôt | `/home/brian/kotak` |
| Sauvegardes | `/srv/kotak-sauvegardes` |

Le cahier des charges (chapitre 07) prévoyait Debian 12. La procédure est écrite pour Ubuntu 24.04 LTS. Les scripts du dépôt ne dépendent pas du système : seules l'installation des paquets et la configuration du pare-feu en dépendent.

Sauf mention contraire, les commandes se lancent sur la VM, connecté en `brian`, depuis `/home/brian/kotak`. Aucun mot de passe n'est tapé dans une commande : ils sont générés directement dans le fichier `.env` de la VM. Dans les commandes, `<id-caisse>` et `<jeton>` sont à remplacer.

| Procédure du cahier des charges (chapitre 09) | Où la trouver |
|---|---|
| Installation initiale | Sections 1 à 12, dans l'ordre |
| Déploiement d'une version | « Mise à jour d'une version » |
| Démarrage et arrêt | « Démarrage et arrêt » |
| Sauvegarde et restauration | `docs/exploitation.md` |
| Diagnostic | « Contrôle quotidien » et « Diagnostic » |

## 1. Machine virtuelle Azure

Créer la VM dans le portail Azure avec les valeurs suivantes.

| Paramètre | Valeur |
|---|---|
| Image | Ubuntu Server 24.04 LTS |
| Taille | Standard_B2s ou équivalent : 2 vCPU, 4 Go de mémoire. Taille indicative, tirée du dimensionnement du cahier des charges. |
| Disque du système | 64 Go. Le cahier des charges demande 50 Go au minimum ; l'image propose 30 Go par défaut. |
| Authentification | Clé publique SSH, nom d'utilisateur `brian` |
| Adresse IP publique | Statique |
| Ports d'entrée publics | SSH (22), HTTP (80) et HTTPS (443) ; la source du port 22 est restreinte ensuite (tableau ci-dessous) |

**Clé SSH.** La clé est créée sur le poste de l'administrateur et la clé privée n'en sort pas. Coller dans Azure le contenu de la clé publique, `~/.ssh/id_ed25519.pub` :

```bash
ssh-keygen -t ed25519
```

**Adresse statique.** La VM est éteinte la nuit. Une adresse dynamique peut changer quand la VM est désallouée : l'enregistrement DNS ne désignerait plus la VM.

**Groupe de sécurité réseau (NSG).** Règles de trafic entrant de la VM :

| Port | Protocole | Source | Rôle |
|---|---|---|---|
| 22 | TCP | Adresse IP publique de l'administrateur | Administration par SSH |
| 80 | TCP | Toutes | Redirection vers HTTPS et défi de Let's Encrypt |
| 443 | TCP | Toutes | Site et API des caisses |

Tout autre trafic entrant venant d'Internet est refusé par la règle par défaut du NSG (`DenyAllInBound`). L'assistant de création d'Azure ouvre le port 22 à toutes les sources : restreindre ensuite la source de cette règle à l'adresse de l'administrateur. Si cette adresse change, mettre la règle à jour, sinon la connexion SSH échoue. Le port 80 reste ouvert à toutes les adresses : Caddy y répond aux défis de Let's Encrypt quand il obtient ou renouvelle le certificat.

## 2. Nom de domaine

Le domaine `koroo.app` est géré dans Cloudflare. Ajouter dans sa zone DNS :

| Type | Nom | Contenu | Proxy | TTL |
|---|---|---|---|---|
| A | `kotak` | Adresse IP publique de la VM | Désactivé (nuage gris, « DNS only ») | Auto |

**Pourquoi sans proxy.** Caddy obtient lui-même un certificat Let's Encrypt pour `kotak.koroo.app` et le renouvelle seul. Il faut pour cela que le nom désigne directement la VM. Avec le proxy (nuage orange), le nom désignerait des adresses de Cloudflare, qui déchiffrerait le trafic avec son propre certificat : le chiffrement ne serait plus de bout en bout entre le poste de caisse et Caddy, comme le demande le cahier des charges (chapitre 08).

Créer l'enregistrement avant le premier démarrage de Kotak (section 8). Vérifier depuis un poste que le nom renvoie l'adresse de la VM :

```bash
nslookup kotak.koroo.app
```

## 3. Premier accès SSH et pare-feu

Depuis le poste de l'administrateur (l'adresse IP de la VM fonctionne aussi) :

```bash
ssh brian@kotak.koroo.app
```

Mettre le système à jour. Si le message « System restart required » s'affiche, redémarrer avec `sudo reboot` et se reconnecter.

```bash
sudo apt update && sudo apt upgrade -y
```

**Connexion par clé uniquement.** Azure ferme la connexion par mot de passe quand la VM est créée avec une clé SSH. La commande suivante doit afficher `passwordauthentication no` :

```bash
sudo sshd -T | grep -i passwordauthentication
```

Si elle affiche `passwordauthentication yes`, fermer la connexion par mot de passe, puis relancer la commande de contrôle :

```bash
echo 'PasswordAuthentication no' | sudo tee /etc/ssh/sshd_config.d/00-kotak.conf
sudo systemctl reload ssh
```

**Pare-feu ufw.** ufw est installé mais inactif sur Ubuntu. Autoriser SSH avant de l'activer, sinon plus aucune connexion SSH n'est possible. `ufw enable` demande une confirmation : répondre `y`.

```bash
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
sudo ufw status verbose
```

`ufw status verbose` doit afficher `Status: active`, `deny (incoming)` et les règles `OpenSSH`, `80/tcp` et `443/tcp` (chacune aussi en `(v6)`).

- Le filtrage du port 22 par adresse source est fait dans le NSG (section 1). ufw ajoute une seconde barrière, sur la VM.
- Docker écrit ses propres règles de filtrage pour les ports qu'il publie (80 et 443) : ces deux ports restent joignables même sans règle ufw. Le NSG est donc le vrai filtre devant eux. Les conteneurs `php` et `db` ne publient aucun port : rien d'autre n'est exposé.

## 4. Fuseau horaire

Les images Ubuntu d'Azure sont réglées en UTC. Les conteneurs `php` et `db` sont déjà à l'heure de Paris (`TZ` dans `docker-compose.yml`, `date.timezone` dans le `Dockerfile`). Les tâches planifiées et les noms des sauvegardes (`kotak-AAAAMMJJ-HHMM.sql.gz`) suivent en revanche l'heure de la VM. En UTC, la sauvegarde de 20h00 aurait lieu à 21h00 à Paris en hiver et à 22h00 en été, peut-être après l'arrêt de la VM.

```bash
sudo timedatectl set-timezone Europe/Paris
sudo systemctl restart cron
timedatectl
```

`timedatectl` doit afficher `Time zone: Europe/Paris`. Le redémarrage de `cron` lui fait prendre le nouveau fuseau.

## 5. Docker et Git

Les scripts appellent `docker compose` (Compose v2, en deux mots). Le paquet `docker-compose` (v1, commande avec un tiret) ne convient pas.

```bash
sudo apt install -y docker.io docker-compose-v2 docker-buildx git curl
sudo systemctl enable --now docker
sudo usermod -aG docker brian
```

Se déconnecter (`exit`) puis se reconnecter, pour que l'appartenance au groupe `docker` soit prise en compte. Vérifier ensuite, sans `sudo` :

```bash
docker compose version
docker ps
```

- `docker-buildx` fournit BuildKit, le moteur de construction des images.
- `systemctl enable` fait démarrer Docker avec la VM : c'est ce qui relance les conteneurs chaque matin (voir « Démarrage et arrêt »).
- Le groupe `docker` est nécessaire aux tâches planifiées, lancées en `brian` sans `sudo`. Il donne des droits équivalents à root : n'y mettre que l'administrateur.
- Autre possibilité : le dépôt officiel de Docker (paquets `docker-ce`, `docker-buildx-plugin`, `docker-compose-plugin`), installé selon la procédure pour Ubuntu de docs.docker.com. Ne pas mélanger les deux installations.

## 6. Clonage du dépôt

```bash
git clone https://github.com/Brian-Emp/kotak.git /home/brian/kotak
cd /home/brian/kotak
```

Si le dépôt GitHub est privé, `git clone` et `git pull` demandent un identifiant : donner un jeton d'accès personnel GitHub à la place du mot de passe. Ce jeton n'est écrit dans aucun fichier.

Le modèle `deploiement/cron-kotak` lance les tâches sous l'utilisateur `brian`. `scripts/installer-cron.sh` adapte les chemins au dossier réel, mais pas le nom d'utilisateur : avec un autre utilisateur, modifier ce nom dans `deploiement/cron-kotak` avant la section 10.

## 7. Fichier .env de production

Le fichier `.env`, à la racine du dépôt, porte la configuration et tous les secrets. Il n'est jamais versionné (`.gitignore`) ni copié dans les images (`.dockerignore`). Symfony ne lit aucun fichier `.env` : c'est `docker compose` qui passe les variables aux conteneurs.

```bash
cp .env.example .env
chmod 600 .env
```

| Variable | Valeur sur la VM |
|---|---|
| `KOTAK_DOMAIN` | `kotak.koroo.app` |
| `MYSQL_DATABASE` | `kotak` |
| `MYSQL_MIGRATION_USER`, `MYSQL_APP_USER`, `MYSQL_BACKUP_USER` | `kotak_migration`, `kotak_app`, `kotak_sauvegarde` |
| `MYSQL_ROOT_PASSWORD`, `MYSQL_MIGRATION_PASSWORD`, `MYSQL_APP_PASSWORD`, `MYSQL_BACKUP_PASSWORD` | Générés, tous différents, lettres et chiffres seulement |
| `APP_ENV` | `prod` |
| `APP_SECRET` | Généré |
| `COMPOSE_FILE` | Laissé en commentaire : cette ligne ne sert que sur le poste de développement |
| `KOTAK_MOT_DE_PASSE_DEMO` | Mot de passe commun des comptes de démonstration, choisi à l'installation |
| `SAUVEGARDE_DOSSIER` | `/srv/kotak-sauvegardes` |

**Valeurs et secrets.** Les mots de passe MySQL sont placés tels quels dans une adresse de connexion : lettres et chiffres seulement. `openssl rand -hex` ne produit que des chiffres et les lettres de a à f. Les commandes suivantes écrivent les valeurs dans `.env` sans les afficher :

```bash
sed -i -e 's#^KOTAK_DOMAIN=.*#KOTAK_DOMAIN=kotak.koroo.app#' -e 's#^APP_ENV=.*#APP_ENV=prod#' -e 's#^SAUVEGARDE_DOSSIER=.*#SAUVEGARDE_DOSSIER=/srv/kotak-sauvegardes#' .env
for VARIABLE in MYSQL_ROOT_PASSWORD MYSQL_MIGRATION_PASSWORD MYSQL_APP_PASSWORD MYSQL_BACKUP_PASSWORD; do sed -i "s#^$VARIABLE=.*#$VARIABLE=$(openssl rand -hex 16)#" .env; done
sed -i "s#^APP_SECRET=.*#APP_SECRET=$(openssl rand -hex 32)#" .env
```

**Mot de passe de démonstration.** Renseigner `KOTAK_MOT_DE_PASSE_DEMO` à la main, en lettres et chiffres (dans `.env`, `docker compose` interprète le caractère `$`). Le garder dans un gestionnaire de mots de passe : c'est lui qui ouvre les comptes de démonstration.

```bash
nano .env
```

**Contrôle, sans afficher de secret.** La première commande doit afficher les lignes `KOTAK_DOMAIN`, `APP_ENV` et `SAUVEGARDE_DOSSIER` avec les valeurs du tableau, et aucune ligne `COMPOSE_FILE`. La deuxième doit afficher `5`. La troisième doit afficher `0` : plus aucune valeur d'exemple (`aremplacer`) ne reste.

```bash
grep -E '^(KOTAK_DOMAIN|APP_ENV|SAUVEGARDE_DOSSIER|COMPOSE_FILE)=' .env
grep -cE '^(MYSQL_ROOT_PASSWORD|MYSQL_MIGRATION_PASSWORD|MYSQL_APP_PASSWORD|MYSQL_BACKUP_PASSWORD)=[0-9a-f]{32}$|^APP_SECRET=[0-9a-f]{64}$' .env
grep -c aremplacer .env
```

**À savoir.**

- `APP_ENV=prod` est obligatoire sur la VM. L'image de production est construite sans les paquets de développement : en `dev`, l'application ne démarre pas.
- `MYSQL_ROOT_PASSWORD`, `MYSQL_MIGRATION_USER` et `MYSQL_MIGRATION_PASSWORD` ne sont lus par MySQL qu'à la création du volume `db_data`, au premier démarrage. Les modifier ensuite dans `.env` ne change rien dans la base, et les scripts, qui lisent `.env`, ne pourraient plus s'y connecter. Le fichier doit donc être complet avant la section 8.
- `MYSQL_APP_PASSWORD` et `MYSQL_BACKUP_PASSWORD` peuvent être changés plus tard : `scripts/comptes-mysql.sh` les réapplique à chaque lancement, puis `docker compose up -d` recrée `php` avec le nouveau mot de passe.

## 8. Construction et démarrage

```bash
docker compose up -d --build
docker compose ps
```

La première construction prend plusieurs minutes : téléchargement des images de PHP, Composer, Caddy et MySQL, puis installation des dépendances. Relancer `docker compose ps` jusqu'à voir les trois services `caddy`, `php` et `db` en marche, et `(healthy)` pour `db`. Au premier démarrage, MySQL initialise son volume avant de répondre.

Caddy demande son certificat dès son démarrage. Vérifier qu'il l'a obtenu (ligne `certificate obtained successfully`) :

```bash
docker compose logs caddy | grep -i certificate
```

À ce stade, le site répond par des erreurs : la base est vide et le compte `kotak_app`, utilisé par `php`, n'existe pas encore.

## 9. Base de données

**Migrations et comptes.** Les migrations passent par le compte de migration. `scripts/comptes-mysql.sh` crée ensuite `kotak_app` et `kotak_sauvegarde`, avec leurs droits table par table (détail dans `docs/exploitation.md`, « Comptes de base de données »). Le troisième compte, `kotak_migration`, a été créé par MySQL au premier démarrage.

```bash
scripts/console-migration.sh doctrine:migrations:migrate --no-interaction
scripts/comptes-mysql.sh
```

**Données de démonstration.** Deux possibilités :

| Jeu de données | Commande |
|---|---|
| Référentiels seuls : taux de TVA, organisations, boutiques, rayons, caisses, produits, utilisateurs | `scripts/console-migration.sh doctrine:fixtures:load --no-interaction` |
| Les mêmes, avec un an d'activité : sessions, ventes, annulations, comptages, clôtures | `scripts/reinitialiser-demo.sh --historique`, puis répondre `oui` |

`scripts/reinitialiser-demo.sh` supprime et recrée toute la base, applique les migrations, charge les données, ajoute l'historique et relance `scripts/comptes-mysql.sh`. Toutes les données présentes sont perdues : à réserver à une installation neuve ou à la préparation d'une démonstration.

Principaux comptes de démonstration, tous avec le mot de passe `KOTAK_MOT_DE_PASSE_DEMO` :

| Courriel | Rôle |
|---|---|
| `admin@kotak.test` | Administrateur éditeur |
| `claire.berthier@maison-berthier.test` | Gérante, Maison Berthier |
| `marc.dupuis@maison-berthier.test` | Comptable, Maison Berthier |
| `julien.mercier@maison-berthier.test` | Responsable, boutique Croix-Rousse |
| `lea.fontaine@maison-berthier.test` | Caissière, boutique Croix-Rousse |
| `paul.martin@boucherie-martin.test` | Gérant, Boucherie Martin |

## 10. Tâches planifiées

```bash
scripts/installer-cron.sh
```

Le script demande `sudo`. Il :

- crée le dossier `SAUVEGARDE_DOSSIER` (`/srv/kotak-sauvegardes`), propriété de `brian`, en droits 700 ;
- installe `deploiement/cron-kotak` dans `/etc/cron.d/kotak` (propriétaire root, droits 644), avec le chemin réel du dépôt et du dossier des sauvegardes, puis affiche les tâches installées.

| Tâche | Quand | Script | Résultat |
|---|---|---|---|
| Sauvegarde | Tous les jours à 20h00 | `scripts/sauvegarde.sh` | `kotak-AAAAMMJJ-HHMM.sql.gz`, ligne dans `sauvegardes.log` |
| Test de restauration | Le dimanche à 20h30 | `scripts/test-restauration.sh` | `restauration-AAAAMMJJ-HHMM.txt` |
| Supervision | Toutes les 30 minutes, de 8h00 à 21h30 | `scripts/sante.sh` | Ligne dans `sante.log` |

Tous ces fichiers sont dans `/srv/kotak-sauvegardes`, avec `cron.log`. Ce fichier reçoit la sortie de la sauvegarde et du test de restauration, et seulement les messages d'erreur de la supervision. La sauvegarde, sa rétention et la restauration sont décrites dans `docs/exploitation.md`.

**Supervision.** `scripts/sante.sh` appelle `https://<KOTAK_DOMAIN>/sante` et vérifie qu'une sauvegarde `kotak-*.sql.gz` de moins de 48 heures existe dans `SAUVEGARDE_DOSSIER`. Il ajoute à `sante.log` une ligne datée, `OK` ou `ÉCHEC`, avec le code et la réponse de `/sante` puis le nom de la dernière sauvegarde (ou « aucune sauvegarde de moins de 48 h »), et sort en erreur en cas d'échec. Exemple :

```
2026-12-15 09:00:01 OK adresse /sante : code 200 {"application":"ok","base":"ok"} ; dernière sauvegarde kotak-20261214-2000.sql.gz
```

Lancé à la main, le script affiche aussi cette ligne. Le code `000` signifie que le site n'a pas répondu du tout. Le contrôle de la sauvegarde est fait par ce script, sur la VM, et non par l'adresse `/sante` : le conteneur `php` n'a pas accès au dossier des sauvegardes (droits 700 de `brian`). Comme le prévoit le cahier des charges, le résultat est consigné, sans alerte automatique : `sante.log` se lit lors du contrôle quotidien.

**Première sauvegarde.** Sans sauvegarde, la supervision note `ÉCHEC` jusqu'à 20h00. Lancer tout de suite une sauvegarde et son test de restauration, puis la supervision. Le test doit finir par « Démonstration réussie », et la ligne affichée par `scripts/sante.sh` doit indiquer `OK`.

```bash
scripts/demo-sauvegarde.sh
scripts/sante.sh
```

## 11. Jetons des caisses

Kotak n'a pas d'écran de saisie des ventes. La caisse externe envoie ventes, annulations et mouvements à l'API `/api`, avec le jeton de sa caisse dans l'en-tête `Authorization: Bearer <jeton>`. Les données de démonstration créent les caisses sans jeton.

Lister les caisses et leur identifiant (lecture seule) :

```bash
docker compose exec php bin/console dbal:run-sql --force-fetch "SELECT BIN_TO_UUID(c.id) AS id, b.nom AS boutique, c.libelle FROM caisse c JOIN boutique b ON b.id = c.boutique_id ORDER BY b.nom, c.libelle"
```

L'identifiant se lit aussi dans l'adresse de la page d'une caisse (`/caisses/<id-caisse>`), connecté en gérante. Générer ensuite un jeton pour chaque caisse :

```bash
docker compose exec php bin/console app:jeton-caisse <id-caisse>
```

Le jeton (64 caractères hexadécimaux) s'affiche une seule fois : seule son empreinte SHA-256 est enregistrée. L'ancien jeton de la caisse cesse aussitôt de fonctionner.

**Régénérer avant une démonstration.** Un ancien jeton a été visible sur une capture d'écran. Tant qu'il est valide, il permet d'envoyer des ventes à sa caisse dès qu'une session y est ouverte. Régénérer les jetons de toutes les caisses avant chaque démonstration invalide les anciens. Ne pas montrer le terminal pendant la génération (capture, partage d'écran). Les jetons sont aussi à refaire après `scripts/reinitialiser-demo.sh`, qui recrée les caisses avec de nouveaux identifiants.

**Essai.** Se connecter avec un compte caissier de la boutique de la caisse, ouvrir une session dans « Ma caisse » (fond de caisse, bouton « Ouvrir la caisse »), puis simuler la caisse externe. Sur la VM, sans l'option `--dev` : le certificat de Let's Encrypt est vérifié normalement.

```bash
docker compose exec php bin/console app:simuler-caisse <jeton> --ventes=3
```

## 12. Vérifications

Sur la VM :

```bash
docker compose ps
curl -i https://kotak.koroo.app/sante
curl -I http://kotak.koroo.app
```

| Vérification | Résultat attendu |
|---|---|
| `docker compose ps` | `caddy`, `php` et `db` en marche, `db` en `(healthy)` |
| `https://kotak.koroo.app/sante` | Code 200 et `{"application":"ok","base":"ok"}` |
| `http://kotak.koroo.app` | Redirection permanente (308) vers `https://` |

L'adresse `/sante` est publique et ne renvoie que ces deux informations. Si la base ne répond pas, elle renvoie le code 503 et `{"application":"ok","base":"injoignable"}`.

Depuis un poste distinct de la VM, ouvrir `https://kotak.koroo.app` dans un navigateur. La page de connexion s'affiche sans alerte, avec un certificat délivré par Let's Encrypt pour `kotak.koroo.app` (cadenas de la barre d'adresse). Se connecter avec un compte de démonstration.

Journaux des trois services, en cas de doute :

```bash
docker compose logs --tail=50 caddy php db
```

Contrôles du journal des encaissements, une fois qu'il contient au moins une vente (détail dans `docs/exploitation.md`, « Intégrité du journal ») :

```bash
docker compose exec php bin/console app:verifier-inalterabilite
docker compose exec php bin/console app:verifier-chaine
```

**Validation.** Page de connexion accessible en HTTPS depuis un poste distant, certificat valide (preuve du cahier des charges).

## Mise à jour d'une version

À faire hors des heures d'ouverture des boutiques : les conteneurs sont recréés et le site est brièvement coupé.

1. Sauvegarder la base : `scripts/sauvegarde.sh`.
2. Récupérer la révision : `git pull`. La sortie liste les fichiers modifiés.
3. Comparer les noms des variables de `.env.example` et de `.env` (aucune valeur n'est affichée). Ajouter à `.env` toute variable signalée par `<`.

```bash
diff <(grep -oE '^[A-Z_]+=' .env.example | sort) <(grep -oE '^[A-Z_]+=' .env | sort)
```

4. Reconstruire les images et redémarrer la pile : `docker compose up -d --build`.
5. Appliquer les migrations avec le compte de migration, puis remettre les droits, puisqu'une migration peut créer une table :

```bash
scripts/console-migration.sh doctrine:migrations:migrate --no-interaction
scripts/comptes-mysql.sh
```

6. Si `deploiement/cron-kotak` fait partie des fichiers modifiés, réinstaller les tâches : `scripts/installer-cron.sh`. C'est le cas de la version qui ajoute la supervision par `scripts/sante.sh` : sans cette étape, `/etc/cron.d/kotak` garde l'ancienne liste.
7. Vérifier : `docker compose ps`, puis `curl -i https://kotak.koroo.app/sante` (code 200).
8. Noter la révision en service : `git log -1 --oneline`.

Les volumes `db_data` (base), `caddy_data` (certificats) et `symfony_logs` (journaux de l'application) survivent à la reconstruction. Les images des versions précédentes restent sur le disque sans étiquette : `docker image prune -f` les supprime.

**Validation.** État de santé favorable. La révision n'est pas affichée en pied de page (voir « Limites ») : `git log -1 --oneline` en tient lieu.

## Démarrage et arrêt

| Action | Commande |
|---|---|
| Arrêter Kotak | `docker compose stop` |
| Démarrer Kotak | `docker compose start` |
| Redémarrer un seul service | `docker compose restart php` (ou `caddy`, `db`) |
| Voir l'état, conteneurs arrêtés compris | `docker compose ps -a` |

`docker compose stop` arrête les conteneurs sans rien supprimer. Ne jamais lancer `docker compose down -v` : l'option `-v` supprime les volumes, donc la base (`db_data`) et les certificats (`caddy_data`). Let's Encrypt limite en plus le nombre de certificats délivrés pour un même nom (cinq par semaine).

**Redémarrage de la VM.** Les trois services sont en `restart: unless-stopped` et Docker démarre avec la VM (section 5) : à chaque démarrage, les conteneurs repartent seuls. Exception : un conteneur arrêté à la main par `docker compose stop` reste arrêté après le redémarrage. Le relancer avec `docker compose start`.

**VM éteinte la nuit.** L'arrêter par « Arrêter » dans le portail Azure, ou par l'arrêt automatique de la VM : la machine est alors désallouée. Un arrêt depuis le système (`sudo shutdown`) laisse la VM allouée, donc facturée. Le matin, la démarrer par « Démarrer » dans le portail : Docker et les conteneurs repartent seuls. Les tâches planifiées ne tournent pas quand la VM est éteinte, et cron ne les rattrape pas : la VM doit être allumée à 20h00 (sauvegarde) et le dimanche à 20h30 (test de restauration). La supervision tourne de 8h00 à 21h30. Régler donc l'arrêt automatique après 21h30, en choisissant le fuseau de Paris dans ce réglage (UTC par défaut).

Contrôle après un démarrage :

```bash
docker compose ps
curl -i https://kotak.koroo.app/sante
```

**Validation.** Après `sudo reboot` et une nouvelle connexion SSH, `docker compose ps` montre les trois services en marche, sans autre commande.

## Contrôle quotidien

Trois gestes, comme le demande le cahier des charges : l'état des conteneurs, l'état de santé, la présence de la sauvegarde de la veille au soir.

```bash
docker compose ps
curl -i https://kotak.koroo.app/sante
ls -lt /srv/kotak-sauvegardes | head -n 5
tail -n 5 /srv/kotak-sauvegardes/sante.log
```

## Diagnostic

Dans l'ordre du cahier des charges : état des conteneurs, journaux du proxy, de l'application et de la base, état de santé, espace disque.

```bash
docker compose ps -a
docker compose logs --tail=100 caddy
docker compose logs --tail=100 php
docker compose exec php ls -l var/log
docker compose exec php tail -n 50 var/log/prod-$(date +%F).log
docker compose logs --tail=100 db
curl -i https://kotak.koroo.app/sante
tail -n 20 /srv/kotak-sauvegardes/sante.log
tail -n 5 /srv/kotak-sauvegardes/sauvegardes.log
df -h /
docker system df
```

| Journal | Où le lire | Contenu |
|---|---|---|
| Proxy (Caddy) | `docker compose logs caddy` | Une ligne JSON par requête, avec son code de réponse (`"status"`) |
| Application | `docker compose exec php ls -l var/log` (volume `symfony_logs`) | `prod-AAAA-MM-JJ.log` : erreurs et avertissements, dont les écritures refusées par la base. Un fichier n'existe que pour un jour où un message a été écrit. |
| PHP-FPM | `docker compose logs php` | Démarrage et erreurs de PHP-FPM |
| Base | `docker compose logs db` | Démarrage, arrêt et erreurs de MySQL. Les lignes du serveur sont à l'heure UTC (suffixe `Z`) : une heure de moins que Paris en hiver, deux en été. |
| Supervision | `/srv/kotak-sauvegardes/sante.log` | Une ligne `OK` ou `ÉCHEC` toutes les 30 minutes |
| Sauvegardes | `/srv/kotak-sauvegardes/sauvegardes.log` | `SUCCÈS`, `ÉCHEC`, `SUPPRESSION` |
| Tâches planifiées | `/srv/kotak-sauvegardes/cron.log` et `journalctl -u cron --since today` | Sortie des scripts (erreurs seulement pour la supervision) ; lancement des tâches par cron |

La durée de conservation de chaque journal est donnée dans `docs/exploitation.md`, « Journaux ». Si le conteneur `php` ne démarre pas, les journaux de l'application restent lisibles depuis la VM, dans le volume (le préfixe `kotak_` vient du nom du dossier du dépôt ; `docker volume ls` donne le nom exact) :

```bash
sudo ls -l /var/lib/docker/volumes/kotak_symfony_logs/_data
```

Pour isoler les erreurs serveur dans le journal du proxy :

```bash
docker compose logs caddy | grep '"status":5'
```

| Symptôme | Vérifier | Cause probable et action |
|---|---|---|
| `/sante` répond 503, `"base":"injoignable"` | `docker compose ps -a`, `docker compose logs --tail=50 db` | Base arrêtée ou en échec : `docker compose start db`. Juste après une installation ou une restauration : `scripts/comptes-mysql.sh` n'a pas été lancé. |
| `/sante` répond 502, sans JSON | `docker compose ps -a`, `docker compose logs --tail=50 php` | Conteneur `php` arrêté ou en échec : `docker compose start php`. |
| Site injoignable (délai dépassé) | VM allumée, `nslookup kotak.koroo.app`, règles du NSG, `docker compose ps` | VM éteinte, adresse IP changée, port fermé dans le NSG, `caddy` arrêté. |
| Alerte de certificat | `docker compose logs caddy`, lignes `error` | Nom qui ne désigne pas la VM, proxy Cloudflare activé, port 80 fermé dans le NSG, enregistrement CAA du domaine qui n'autorise pas Let's Encrypt. |
| Erreur 500 | Journal de l'application du jour | Le message de l'erreur y figure. |
| L'API répond 401 à une caisse | Message de la réponse | Jeton absent, faux ou remplacé, caisse inactive, organisation suspendue. Générer un nouveau jeton (section 11), réactiver la caisse (gérante) ou l'organisation (éditeur). |
| L'API répond 409 à une caisse | Message de la réponse, écran « Ma caisse » | « Aucune session ouverte » : ouvrir une session sur la caisse. Pour une annulation, la vente peut aussi être déjà annulée. |
| Connexion refusée après plusieurs essais | Message de la page de connexion | Cinq tentatives par minute pour un même compte depuis une même adresse : attendre une minute. |
| Un utilisateur est renvoyé à la page de connexion | Écran « Utilisateurs » de la gérante, écran « Organisations » de l'éditeur | Compte désactivé ou organisation suspendue : la session est fermée à la requête suivante. |
| `ÉCHEC` dans `sante.log` | Détail de la ligne, `/sante`, liste du dossier des sauvegardes | Site ou base en panne, ou aucune sauvegarde de moins de 48 heures. |
| Pas de sauvegarde du jour | `sauvegardes.log`, `cron.log`, `journalctl -u cron --since today`, `ls -l /etc/cron.d/kotak` | VM éteinte à 20h00, tâches non installées, échec de `mysqldump` (voir `docs/exploitation.md`). |
| Disque presque plein | `df -h /`, `docker system df` | Images des versions précédentes : `docker image prune -f`. Les sauvegardes sont limitées à sept fichiers. |

Après plus de 48 heures sans sauvegarde, par exemple une VM éteinte tout un week-end, les lignes `ÉCHEC` sont attendues dès le démarrage : elles cessent après la sauvegarde de 20h00, ou tout de suite après un `scripts/sauvegarde.sh`.

**Incident provoqué.** Le cahier des charges demande qu'un incident provoqué soit identifié à partir des journaux seuls. Arrêter la base, constater l'incident, puis la redémarrer. Le site est indisponible pendant l'essai.

```bash
docker compose stop db
curl -i https://kotak.koroo.app/sante
scripts/sante.sh
docker compose ps -a
docker compose logs --tail=5 caddy
docker compose logs --tail=5 db
docker compose start db
```

Résultat attendu : code 503 et `{"application":"ok","base":"injoignable"}` ; une ligne `ÉCHEC ... code 503` affichée et ajoutée à `sante.log` ; `db` à l'état `Exited` dans `docker compose ps -a` ; des lignes `"uri":"/sante"` avec `"status":503` dans le journal de Caddy ; la ligne `Received SHUTDOWN` dans le journal de MySQL. Une fois `db` revenu en `(healthy)`, `/sante` répond de nouveau 200.

## Limites

- **Révision.** La révision déployée n'est pas affichée en pied de page, contrairement au cahier des charges. `git log -1 --oneline`, sur la VM, la donne.
- **État de santé.** `/sante` vérifie l'application et la base, pas l'âge de la dernière sauvegarde : ce troisième contrôle est fait par `scripts/sante.sh`. Une sauvegarde manquante se voit donc dans `sante.log`, pas dans le code de réponse de `/sante`.
- **VM éteinte.** Une tâche planifiée dont l'heure passe pendant que la VM est éteinte n'est pas rattrapée.
- **Journaux techniques.** 14 jours pour l'application (rotation de Monolog) et 5 fichiers de 10 Mo par service pour les journaux Docker, au lieu des 30 jours du cahier des charges. Le journal des requêtes lentes de MySQL n'est pas activé.
- **Dossier des sauvegardes.** `/srv/kotak-sauvegardes`, au lieu de `/srv/sauvegardes` dans le cahier des charges (chapitre 07). Les sauvegardes restent sur le disque de la VM (voir `docs/exploitation.md`, « Limites et évolutions »).
- **Sous-domaine de koroo.app.** À la déconnexion, Kotak envoie l'en-tête `Clear-Site-Data` avec `cookies`. Chrome efface alors les cookies de tout le domaine `koroo.app`, et pas seulement ceux de `kotak.koroo.app`. C'est un choix assumé.
- **Docker et ufw.** Les ports publiés par Docker (80 et 443) ne passent pas par les règles ufw. Le filtrage repose sur le NSG d'Azure.
