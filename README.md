# astral-db-fake

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![Version](https://img.shields.io/badge/version-0.3.0-blue)](./CHANGELOG.md)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](./LICENSE)
[![Tests](https://img.shields.io/badge/tests-PHPUnit-9933CC)](./phpunit.xml)

## Présentation

**astral-db-fake** remplit la base **vide** d'une application [Astral PHP](https://github.com/astral-php/astral) avec des données inventées, pour essayer, démontrer ou tester la pagination.

**État : 0.3.0, SQLite et MySQL.**

Pour copier des données réelles en les masquant, voir [astral-mask](https://github.com/astral-php/astral-mask).

## Fonctionnalités disponibles

- `db:fake:inspect` : montre ce qui serait écrit, colonne par colonne.
- `db:fake` : remplit les tables vides avec des données inventées, dont un compte administrateur.
- Relations déclarées, ou déduites du nom (`user_id` vers `users`) ; cycles gérés.
- Unicité, longueurs et nullabilité respectées.
- Recette `config/db-fake.json` et graine reproductible.
- Files de travaux, sessions, jetons de connexion et `migrations` ignorés.
- SQLite et MySQL (testé en 8.4.3).
- Cas limites sur demande (`--edge-cases`).
- Avertissement si un déclencheur peut écrire ailleurs.
- Refus hors développement (`APP_ENV`) ou si la table n'est pas vide ; une seule transaction.

## Installation et configuration

PHP 8.3+, `pdo_sqlite` (`pdo_mysql` pour MySQL), `astral-core` ^2.1.

```bash
composer require --dev astral-php/astral-db-fake:^0.3
```

Dans `config/console.php` :

```php
return [
    'commands' => class_exists(\Astral\DbFake\Console\FakeCommand::class) ? [
        \Astral\DbFake\Console\InspectCommand::class,
        \Astral\DbFake\Console\FakeCommand::class,
    ] : [],
];
```

Application qui enregistre ses commandes dans `bin/console` :

```php
if (class_exists(\Astral\DbFake\Console\FakeCommand::class)) {
    foreach (\Astral\DbFake\Console\AbstractCommand::all() as $command) {
        $console->register($command);
    }
}
```

La base vient de `config/database.php` : après un passage en MySQL, lancer `migrate`, puis la même commande.

## Exemples d'utilisation

```bash
php astral migrate
php astral db:fake:inspect
php astral db:fake --count=200
```

| Option de `db:fake` | Défaut | Effet |
|---|---|---|
| `--count=<n>` | 20 | lignes par table sans réglage dans la recette |
| `--seed=<entier>` | tirée et affichée | mêmes valeurs à schéma, recette et date de référence identiques |
| `--table=<a,b>` | toutes | limite à certaines tables |
| `--recipe=<fichier>` | `config/db-fake.json` | autre recette |
| `--admin=<adresse>` | `admin@demo.test` | adresse de l'administrateur, en `.test` |
| `--dry-run` | | n'écrit rien |
| `--edge-cases` | | ajoute des cas limites (voir plus bas) |

Le mot de passe, commun à tous les comptes, est affiché une seule fois.

| Code | Sens |
|---|---|
| 0 | succès |
| 1 | erreur interne |
| 2 | refus |
| 3 | colonne obligatoire impossible à remplir |

## Cas limites

`db:fake --edge-cases` met, à partir de cinq lignes par table :

| Ligne | Contenu des colonnes concernées |
|---|---|
| 2 | texte à la longueur maximale déclarée (1000 caractères sans limite) |
| 3 | accents, apostrophe et guillemets |
| 4 | emojis (sauf colonnes MySQL qui ne sont pas en `utf8mb4`) |
| 5 | `NULL` dans les colonnes qui l'acceptent |

Sont concernés les noms, titres, textes, rues et villes ; les e-mails et les mots de passe restent ordinaires.

## Mesures

10 000 lignes par table, sur un poste de développement (PHP 8.3, MySQL 8.4.3) :

| Schéma | SQLite | MySQL |
|---|---|---|
| starter (comptes) | 0,6 s | 2,7 s |
| forum (toutes les tables) | 5,2 s | 17,4 s |

## Recette

Un schéma ne dit pas tout : les statuts possibles, par exemple. `db:fake:inspect` signale les colonnes à préciser.

```json
{
  "date": "2026-12-01",
  "tables": {
    "blog_categories": { "count": 5 },
    "blog_posts": {
      "count": 40,
      "columns": {
        "status": { "value": "published" },
        "published_at": { "kind": "date" }
      }
    },
    "blog_comments": {
      "count": 80,
      "columns": { "status": { "values": { "approved": 4, "pending": 1 } } }
    }
  }
}
```

| Clé | Effet |
|---|---|
| `date` | date de référence des dates inventées (par défaut : aujourd'hui) |
| `count`, `skip` | nombre de lignes, table ignorée |
| `value` | valeur fixe |
| `values` | liste, ou objet valeur → poids |
| `kind` | `name`, `email`, `date`, `slug`, `title`, `text`, `paragraph`, `integer`, `amount`, `quantity`, `decimal`, `boolean`, `street`, `postal`, `city` |
| `references` | relation `table.colonne` |
| `null` | pourcentage de valeurs vides |

## Limites

- Aucune règle métier : un total de commande ne correspond pas à ses lignes.
- Une table déjà remplie (par une migration) est laissée intacte.
- Les colonnes qui ont une valeur par défaut la gardent : sans recette, les articles du blog restent en brouillon.
- Une adresse e-mail n'est jamais tronquée : une colonne trop courte pour une adresse en `.test` provoque un refus.
- MySQL : les tables doivent être en InnoDB ; MariaDB n'est pas testé.
- Avec la même graine, SQLite et MySQL reçoivent les mêmes valeurs si les migrations créent les mêmes colonnes avec les mêmes valeurs par défaut.

## Tests

```bash
composer install
composer test
```

Les tests MySQL créent puis suppriment des bases `dbfake_test_…` sur le serveur local (variables `DBFAKE_MYSQL_HOST`, `_PORT`, `_USER`, `_PASSWORD`) ; ils sont ignorés s'il est absent.

## Feuille de route

- [x] Phase 1 : garde-fous, SQLite, comptes
- [x] Phase 2 : autres tables, relations, recette, graine
- [x] Phase 3 : MySQL
- [x] Publication sur GitHub
- [x] Enregistrement sur Packagist
- [x] Phase 4 : cas limites, mesures

## Licence

MIT — voir [LICENSE](./LICENSE).
