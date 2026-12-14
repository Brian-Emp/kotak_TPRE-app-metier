# Kotak

Kotak est une application web de gestion de caisse pour les commerces de bouche à plusieurs boutiques, rayons et caisses : ouverture avec un fond, encaissement avec ventilation de la TVA, annulation sans effacement, comptage du tiroir, justification des écarts et clôture de la journée. Le journal des encaissements est inaltérable : le compte MySQL de l'application n'a aucun droit de modification ni de suppression sur ce journal, et chaque écriture est chaînée par SHA-256. Kotak n'a pas d'écran de saisie des ventes (choix B) : la caisse externe envoie ventes, annulations et mouvements d'espèces à l'API `/api` avec un jeton, et la commande `app:simuler-caisse` joue le rôle de cette caisse.

Projet transversal B2, EPSI Lyon. Production : `https://kotak.koroo.app` (VM Azure, éteinte la nuit).

## Stack

| Élément | Version |
|---|---|
| PHP | 8.3 (image `php:8.3-fpm-bookworm`) |
| Symfony | 7.4 |
| Doctrine | ORM 3, DBAL 4, migrations et fixtures |
| Twig | 3 |
| MySQL | 8.4 |
| Caddy | 2.10 (HTTPS automatique, en-têtes de sécurité) |
| Tests | PHPUnit 12, BrowserKit pour les tests fonctionnels |

Pas de framework JavaScript ni de compilation : une feuille `app/public/css/kotak.css` et un script `app/public/js/tableau-de-bord.js`. Symfony ne lit aucun fichier `.env` (`disable_dotenv` dans `app/composer.json`) : ses variables lui sont données par Docker Compose, qui lit le fichier `.env` de la racine.

## Installation locale

**Prérequis** : Docker Desktop (avec la commande `docker compose`) et Git. Les ports 80 et 443 du poste doivent être libres.

1. Cloner le dépôt :

```bash
git clone https://github.com/Brian-Emp/kotak.git && cd kotak
```

2. Créer le fichier `.env` (jamais versionné) à partir de l'exemple :

```bash
cp .env.example .env
```

Puis y changer, pour le poste :

| Variable | Valeur sur le poste |
|---|---|
| `APP_ENV` | `dev` (l'exemple est en `prod`) |
| `KOTAK_DOMAIN` | `localhost` |
| `COMPOSE_FILE` | décommenter la ligne `COMPOSE_FILE=docker-compose.yml:docker-compose.dev.yml` |
| `SAUVEGARDE_DOSSIER` | `sauvegardes` (dossier ignoré par Git) |

Remplacer aussi les valeurs d'exemple de `MYSQL_ROOT_PASSWORD`, `MYSQL_MIGRATION_PASSWORD`, `MYSQL_APP_PASSWORD`, `MYSQL_BACKUP_PASSWORD`, `APP_SECRET` et `KOTAK_MOT_DE_PASSE_DEMO`. Les mots de passe MySQL ne contiennent que des lettres et des chiffres (par exemple `openssl rand -hex 32`). Le mot de passe root et le compte de migration ne sont appliqués qu'à la création du volume `db_data` : les changer ensuite dans `.env` n'a aucun effet.

3. Construire et démarrer les conteneurs, puis attendre que `db` soit `healthy` :

```bash
docker compose up -d --build
docker compose ps
```

4. Installer les dépendances PHP. Sur le poste, le service php est construit sur la cible `php-base`, qui ne contient pas les dépendances, et le dossier `app/` est monté sur `/srv/app` : `app/vendor` est créé par cette commande. À relancer après chaque changement de `app/composer.lock`.

```bash
docker compose exec php composer install
```

5. Créer la base de démonstration. Le script demande de taper `oui`, supprime et recrée la base, applique les migrations, charge le référentiel de TVA et le jeu de démonstration, puis crée les comptes MySQL `kotak_app` et `kotak_sauvegarde`. Avec `--historique`, il ajoute un an d'activité jusqu'à la veille (environ 20 secondes de plus) ; sans l'option, la base ne contient aucune vente.

```bash
scripts/reinitialiser-demo.sh --historique
```

6. Faire confiance au certificat local de Caddy (macOS). Caddy sert `https://localhost` avec sa propre autorité de certification, gardée dans le volume `caddy_data` :

```bash
docker compose cp caddy:/data/caddy/pki/authorities/local/root.crt ~/Downloads/caddy-racine.crt
sudo security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain ~/Downloads/caddy-racine.crt
```

7. Ouvrir `https://localhost`. L'adresse `https://localhost/sante` doit répondre `{"application":"ok","base":"ok"}`.

## Comptes de démonstration

**Maison Berthier** (identifiant client `BERTHIER`) : boutiques « Maison Berthier Croix-Rousse » et « Maison Berthier Villeurbanne », chacune avec 3 rayons, 20 produits, Caisse 1 et Caisse 2, et un seuil d'écart de 5,00 €. **Boucherie Martin** (`MARTIN`) : une boutique, 1 rayon, 3 produits, Caisse 1 et un seul utilisateur, son gérant. Les rôles sont ceux affichés dans l'application. Le mot de passe de tous les comptes est la valeur de `KOTAK_MOT_DE_PASSE_DEMO` dans `.env` au moment du chargement des données. La connexion se fait par le **Courriel** et est limitée à 5 tentatives par minute pour un même courriel depuis une même adresse IP.

| Nom | Rôle | Boutique | Courriel | Arrive sur |
|---|---|---|---|---|
| Administrateur Kotak | Éditeur | aucune | `admin@kotak.test` | Organisations |
| Claire Berthier | Gérante | toutes (Maison Berthier) | `claire.berthier@maison-berthier.test` | Tableau de bord |
| Marc Dupuis | Comptable | toutes (Maison Berthier) | `marc.dupuis@maison-berthier.test` | Clôtures |
| Julien Mercier | Responsable | Croix-Rousse | `julien.mercier@maison-berthier.test` | Ma caisse |
| Léa Fontaine | Caissier | Croix-Rousse | `lea.fontaine@maison-berthier.test` | Ma caisse |
| Hugo Lambert | Caissier | Croix-Rousse | `hugo.lambert@maison-berthier.test` | Ma caisse |
| Sophie Garnier | Responsable | Villeurbanne | `sophie.garnier@maison-berthier.test` | Ma caisse |
| Nicolas Roux | Caissier | Villeurbanne | `nicolas.roux@maison-berthier.test` | Ma caisse |
| Inès Perrin | Caissier | Villeurbanne | `ines.perrin@maison-berthier.test` | Ma caisse |
| Paul Martin | Gérante | toutes (Boucherie Martin) | `paul.martin@boucherie-martin.test` | Tableau de bord |

## Faire tourner une caisse

1. Connecté en gérante, ouvrir « Caisses » puis une caisse, par exemple Caisse 1 de Maison Berthier Croix-Rousse : son UUID est la fin de l'adresse `/caisses/<uuid>`.
2. Générer le jeton de cette caisse. Il ne s'affiche qu'une fois ; un nouveau jeton rend l'ancien inutilisable. À refaire après chaque réinitialisation de la base, car les UUID changent.

```bash
docker compose exec php bin/console app:jeton-caisse <uuid>
```

3. Se déconnecter (bouton « Se déconnecter »), puis se connecter avec un caissier de la même boutique (Léa Fontaine pour Croix-Rousse). Dans « Ma caisse », choisir la **Caisse**, saisir le **Fond de caisse** et cliquer sur « Ouvrir la caisse ».
4. Lancer le simulateur. `--dev` accepte le certificat local de Caddy, que le conteneur php ne connaît pas. Options : `--ventes` (nombre de ventes, 10 par défaut) et `--pause` (millisecondes entre deux ventes, 500 par défaut). Les ventes apparaissent dans le « Journal de la session » de « Ma caisse » au rechargement de la page.

```bash
docker compose exec php bin/console app:simuler-caisse <jeton> --dev
```

## Commandes utiles

| Commande | Rôle |
|---|---|
| `docker compose ps`, `docker compose logs -f <service>` | État et journaux des services `caddy`, `php` et `db`. |
| `docker compose exec php bin/phpunit` | Tests PHPUnit (en `dev` seulement : PHPUnit est une dépendance de développement). |
| `docker compose exec php bin/console lint:container`, puis `lint:twig templates` et `doctrine:schema:validate` | Contrôle des services injectés, des gabarits Twig, du mapping Doctrine et de son accord avec la base. |
| `docker compose exec php bin/console app:verifier-chaine [BERTHIER]` | Contrôle la chaîne des ventes et des mouvements, pour une organisation ou pour toutes. Code 1 en cas d'anomalie. |
| `docker compose exec php bin/console app:verifier-inalterabilite` | Vérifie que la base refuse la modification et la suppression d'une vente (il faut au moins une vente). |
| `scripts/console-migration.sh doctrine:migrations:migrate --no-interaction` puis `scripts/comptes-mysql.sh` | Applique les nouvelles migrations, puis remet les droits des comptes MySQL. |
| `scripts/sauvegarde.sh` | Sauvegarde la base dans `SAUVEGARDE_DOSSIER`. |
| `scripts/test-restauration.sh [fichier]`, `scripts/demo-sauvegarde.sh` | Restaure une sauvegarde dans une base temporaire et compare les tables ; le second enchaîne une sauvegarde et son test. |
| `scripts/sante.sh` | Sur la VM : appelle `/sante` et vérifie qu'une sauvegarde de moins de 48 h existe. |

## Structure du dépôt

```text
kotak/
  .env.example             variables à copier dans .env
  Caddyfile                HTTPS, en-têtes de sécurité, renvoi vers php
  Dockerfile               étapes php-base, php et caddy
  docker-compose.yml       services caddy, php et db
  docker-compose.dev.yml   surcharge du poste : cible php-base, code monté
  deploiement/cron-kotak   tâches planifiées : sauvegarde, test de restauration, santé
  docs/                    exploitation, déploiement, écarts au cahier des charges
  scripts/                 comptes MySQL, migrations, sauvegarde, restauration, santé, cron, démo
  app/                     application Symfony
    migrations/            migrations Doctrine (structure de la base)
    src/Command/           commandes app:* (jeton, simulateur, contrôles, historique)
    src/Controller/        pages, API et adresse /sante
    src/DataFixtures/      référentiel de TVA et jeu de démonstration
    src/Service/           règles métier : vente, annulation, comptage, clôture, TVA, chaînage
    templates/             gabarits Twig
    tests/                 tests PHPUnit
```

## Documentation

- [docs/exploitation.md](docs/exploitation.md) : comptes MySQL, commandes, intégrité du journal, sauvegarde et restauration, état de santé et supervision, journaux, en-têtes de sécurité.
- [docs/deploiement.md](docs/deploiement.md) : installation et mise à jour sur la VM de production.
- [docs/ecarts.md](docs/ecarts.md) : écarts au cahier des charges et limites connues.
