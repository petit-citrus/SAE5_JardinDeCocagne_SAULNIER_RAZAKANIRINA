# SAÉ 5 — Jardins de Cocagne

Projet réalisé dans le cadre de la SAÉ 5 (BUT 3 Informatique, IUT de Saint-Dié-des-Vosges).

Logiciel de gestion commerciale pour le Réseau Cocagne : back office pour la gestion des Jardins (adhérents, abonnements, livraisons) et front office pour l'espace client.

## Équipe

- RAZAKANIRINA Aingo
- SAULNIER Simon

## Stack technique

- **Backend** : PHP / Symfony
- **Moteur de templates** : Twig (+ React pour certains composants interactifs)
- **Base de données** : PostgreSQL

## Installation et lancement du projet

### Prérequis

Pour exécuter le projet en local, vous devez disposer de :

- Git
- Docker Desktop (ou Docker Engine avec Docker Compose)
- Un terminal PowerShell, Bash ou équivalent

PHP, Composer, Symfony et PostgreSQL sont exécutés dans les conteneurs Docker. 

### 1. Récupérer le projet

```bash
git clone https://github.com/petit-citrus/SAE5_JardinDeCocagne_SAULNIER_RAZAKANIRINA.git
cd SAE5_JardinDeCocagne_SAULNIER_RAZAKANIRINA
git switch dev # Se placer sur la branche de développement
git pull origin dev # Récupérer les dernières modifications
```

### 2. Démarrer les conteneurs Docker

Depuis la racine du projet :

```bash
docker compose up -d --build
```

Vérifier que les services sont démarrés :

```bash
docker compose ps
```

Les services attendus sont :

| Service | Description |
|---|---|
| `app` | Application Symfony |
| `database` | Base de données PostgreSQL |
| `mailer` | Service de messagerie Mailpit |

Le service `database` doit être en état `healthy`.

### 3. Installer les dépendances PHP

```bash
docker compose exec app composer install
```

### 4. Initialiser la base de développement

Créer la base si nécessaire :

```bash
docker compose exec app php bin/console doctrine:database:create --if-not-exists
```

Exécuter les migrations :

```bash
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

Charger les données de démonstration :

```bash
docker compose exec app php bin/console doctrine:fixtures:load --no-interaction
```

### 5. Accéder à l'application

Une fois les services démarrés :

- Accueil : http://localhost:8000/
- Composition des paniers : http://localhost:8000/paniers
- Mailpit : http://localhost:8025/

La page `/paniers` permet de préparer une composition à partir des produits et des stocks enregistrés en base.

---

## Exécution des tests

Le projet utilise **PHPUnit** pour vérifier les algorithmes de composition des paniers et le comportement de l'application Symfony.

Les tests fonctionnels utilisent PostgreSQL. Il est donc nécessaire de préparer une base de test avant leur exécution.

### 1. Créer la base de test

```bash
docker compose exec -e APP_ENV=test app php bin/console doctrine:database:create --if-not-exists
```

La configuration Doctrine utilise une base distincte nommée `app_test`.

### 2. Exécuter les migrations dans la base de test

```bash
docker compose exec -e APP_ENV=test app php bin/console doctrine:migrations:migrate --no-interaction
```

### 3. Charger les données nécessaires aux tests

```bash
docker compose exec -e APP_ENV=test app php bin/console doctrine:fixtures:load --no-interaction
```
### 4. Exécuter tous les tests

```bash
docker compose exec -e APP_ENV=test app php bin/phpunit
```

Lors de la dernière validation locale, le résultat était :

```text
OK (31 tests, 109 assertions)
```

NB : Ce résultat est donné à titre de référence et peut évoluer avec les nouvelles fonctionnalités.

### 5. Exécuter uniquement les tests du contrôleur des paniers

```bash
docker compose exec -e APP_ENV=test app php bin/phpunit tests/Controller/PanierControllerTest.php
```

Ces tests vérifient notamment l'ouverture du formulaire, la validation des quantités, la protection CSRF et les répartitions équitable et homogène.

### 6. Exécuter uniquement les tests du service de composition

```bash
docker compose exec -e APP_ENV=test app php bin/phpunit tests/Service/Panier/
```

Cette commande suppose que les fichiers de tests du service sont bien situés dans `tests/Service/Panier/` ; adapter le chemin si nécessaire.

### Résolution des problèmes courants que nous avons rencontrés

**Erreur `database "app_test" does not exist`**

La base de test n'a pas encore été créée. Reprendre les étapes de création et de migration de la base de test.

**Erreur `Connection refused`**

Vérifier que les conteneurs fonctionnent :

```bash
docker compose ps
```

Pour consulter les logs :

```bash
docker compose logs --tail=50 database
docker compose logs --tail=50 app
```

**Erreur `framework.test`**

Vérifier que l'environnement de test est activé et que le fichier `config/packages/test/framework.yaml` contient :

```yaml
framework:
    test: true
```

### Intégration continue

Le projet dispose d'un workflow GitHub Actions dans `.github/workflows/ci.yml`.

Ce workflow est destiné à vérifier automatiquement les dépendances, la syntaxe PHP et les tests PHPUnit lors des Pull Requests vers `dev` ou `main`.

Les tests fonctionnels nécessitent que PostgreSQL soit disponible et que la base de test soit initialisée dans l'environnement CI.

