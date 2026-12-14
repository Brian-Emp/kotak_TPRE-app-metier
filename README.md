# Kotak

Kotak est une application web pour gérer les caisses d'un commerce de bouche qui a plusieurs boutiques.

Le caissier ouvre sa caisse avec un fond, les ventes arrivent de la caisse du magasin, puis il compte son tiroir le soir. Si l'écart est trop grand, un responsable doit le justifier. Le responsable clôture ensuite la journée.

Les ventes ne peuvent être ni modifiées ni supprimées : une erreur se corrige par une annulation. Kotak n'a pas d'écran pour saisir les ventes. La caisse du magasin les envoie à l'API `/api` avec un jeton, et la commande `app:simuler-caisse` joue le rôle de cette caisse.

Projet transversal B2, EPSI Lyon. En ligne : `https://kotak.koroo.app` (la machine est éteinte la nuit).

**Technologies** : PHP 8.3, Symfony 7.4, MySQL 8.4, Caddy 2.10 pour le HTTPS, Docker Compose.

## Lancer Kotak sur son poste

Il faut Docker Desktop et Git. Les ports 80 et 443 doivent être libres.

1. Récupérer le projet :

```bash
git clone https://github.com/Brian-Emp/kotak.git && cd kotak
```

2. Créer le fichier `.env` à partir de l'exemple. Ce fichier contient les mots de passe : il n'est jamais envoyé sur Git.

```bash
cp .env.example .env
```

Dans `.env`, mettre `APP_ENV=dev`, `KOTAK_DOMAIN=localhost` et `SAUVEGARDE_DOSSIER=sauvegardes`, et enlever le `#` devant la ligne `COMPOSE_FILE`. Remplacer ensuite chaque `aremplacer` par un mot de passe fait de lettres et de chiffres, par exemple généré avec `openssl rand -hex 16`.

3. Démarrer les conteneurs, installer les dépendances et créer la base de démonstration (taper `oui` quand le script le demande) :

```bash
docker compose up -d --build
docker compose exec php composer install
scripts/reinitialiser-demo.sh --historique
```

4. Ouvrir `https://localhost`. Le navigateur prévient que le certificat est inconnu : c'est le certificat local de Caddy. Sur macOS, cette commande le rend fiable :

```bash
docker compose cp caddy:/data/caddy/pki/authorities/local/root.crt ~/Downloads/caddy-racine.crt
sudo security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain ~/Downloads/caddy-racine.crt
```

## Comptes de démonstration

Tous les comptes ont le même mot de passe : la valeur de `KOTAK_MOT_DE_PASSE_DEMO` dans `.env`.

| Courriel | Rôle |
|---|---|
| `admin@kotak.test` | Éditeur de Kotak |
| `claire.berthier@maison-berthier.test` | Gérante de Maison Berthier |
| `marc.dupuis@maison-berthier.test` | Comptable |
| `julien.mercier@maison-berthier.test` | Responsable de la boutique Croix-Rousse |
| `lea.fontaine@maison-berthier.test` | Caissière de la boutique Croix-Rousse |

## Faire tourner une caisse

1. En gérante, ouvrir « Caisses », puis une caisse. Son identifiant est la fin de l'adresse `/caisses/<id-caisse>`.
2. Créer le jeton de la caisse. Il ne s'affiche qu'une fois.

```bash
docker compose exec php bin/console app:jeton-caisse <id-caisse>
```

3. Se connecter en caissière, ouvrir « Ma caisse », choisir la caisse, saisir le fond, puis cliquer sur « Ouvrir la caisse ».
4. Envoyer des ventes. L'option `--dev` accepte le certificat local.

```bash
docker compose exec php bin/console app:simuler-caisse <jeton> --dev
```

## Tests

```bash
docker compose exec php bin/phpunit
```

## Documentation

- [docs/exploitation.md](docs/exploitation.md) : architecture, installation sur la VM, mise à jour, sécurité, sauvegarde et restauration, journaux et supervision.
- [docs/ecarts.md](docs/ecarts.md) : ce qui diffère du cahier des charges, et pourquoi.
