---
name: php-best-practices
description: Règles PHP 8.4 pour la codebase UPTEP (uptep-site) — dérivées du skill communautaire php-best-practices v2.2.0 (MIT) et adaptées aux conventions du projet. À utiliser lors de l'écriture, la revue ou l'audit de code PHP dans ce dépôt. Se déclenche sur « review PHP », « audit PHP », « bonnes pratiques PHP ».
license: MIT
metadata:
  author: php-community (amont), adapté pour UPTEP
  version: "2.2.0-uptep.1"
  phpVersion: "8.4"
  source: https://github.com/asyrafhussin/agent-skills/tree/main/skills/php-best-practices
---

# PHP Best Practices — UPTEP (uptep-site)

Règles dérivées du skill communautaire [php-best-practices v2.2.0](https://github.com/asyrafhussin/agent-skills/tree/main/skills/php-best-practices) (licence MIT), adaptées à la codebase `uptep-site` : PHP 8.4 procédural sans Composer, PDO PostgreSQL, déploiement sous `/home/uptep`.

## Contexte du projet (à lire avant toute règle)

- **PHP 8.4** avec PDO PostgreSQL et mbstring. Ne jamais suggérer de syntaxe postérieure à 8.4.
- **Style procédural**, pas de classes PSR-4 ni de Composer : les fonctions utilitaires vivent dans `app/bootstrap.php` (`db()`, `e()`, `post()`, `csrf()`, `validCsrf()`, `redirect()`, `config()`…). Les règles PSR-4/PSR-12 sur les classes ne s'appliquent pas telles quelles ; appliquer l'esprit (lisibilité, une responsabilité par fonction) au style procédural existant.
- **`public/` est le seul répertoire exposé au web** ; `app/`, `bin/`, `database/` sont privés (`/home/uptep/private/...` en production).
- **Deux bases** : `uptep` (lecture/écriture) et `fzzz` (lecture seule, `SET default_transaction_read_only = on`), accessibles via `db()` et `db(true)`.
- **Identifiants et commentaires en français**, comme le reste du code.
- Chemins absolus en dur (`/home/uptep/...`) : c'est le déploiement cible, ne pas les « corriger ».

## 1. Typage (CRITICAL)

- `declare(strict_types=1);` en première ligne de **chaque** fichier PHP — déjà la norme (74/76 fichiers), à conserver sur 100 %.
- Typer tous les paramètres et retours des fonctions : `function e(string $value): string`, `function redirect(string $path): never`.
- Types nullables explicites (`?array`, `?string`) quand `null` est une valeur valide — ex. `userRecord(int $id): ?array`.
- Éviter `mixed` sauf aux frontières (données JSON, `$_POST`) ; dans ce cas valider immédiatement (voir `botNumber(mixed $value)` dans `app/bot-convoys.php`).
- `void` pour les fonctions sans retour, `never` pour celles qui terminent (`redirect()`), jamais de retour implicite.

## 2. Sécurité (CRITICAL)

- **SQL** : toujours des requêtes préparées PDO avec `PDO::ATTR_EMULATE_PREPARES => false` (déjà configuré dans `db()`). Jamais de concaténation de variables dans le SQL.
- **Échappement HTML** : toujours passer par le helper `e()` (`htmlspecialchars` avec `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8) pour toute sortie dans du HTML. Ne jamais échapper « à la main » avec des flags différents.
- **CSRF** : tout formulaire POST doit appeler `validCsrf()` avant traitement ; le jeton est émis par `csrf()`.
- **Mots de passe** : `password_hash()` / `password_verify()` uniquement, avec `password_needs_rehash()` si l'algorithme évolue. Jamais MD5/SHA1.
- **Sessions** : cookies Secure/HttpOnly, `session.use_strict_mode=1`, SameSite=Lax — conserver la configuration existante.
- **Entrées** : valider toute donnée externe (`$_POST`, `$_GET`, JSON du bot, en-têtes) avant usage — filtre `filter_var`, regex `\A...\z`, bornes de longueur, typage via des fonctions dédiées comme `botNumber()`.
- **Secrets** : jamais de secret dans le dépôt ; config via `config.json` / `bot-api.json` privés lus avec `JSON_THROW_ON_ERROR`. Ne pas logger de tokens, IDs Discord complets ou mots de passe.
- **Upload** : aucun upload utilisateur dans ce projet ; si besoin futur, stocker hors racine web et valider type/taille/nom.

## 3. Gestion des erreurs (HIGH)

- Lever des exceptions typées : `DomainException` avec code HTTP pour l'API bot (ex. `throw new DomainException('...', 422)`), `RuntimeException`/`JsonException` ailleurs. Créer des exceptions dédiées plutôt que `\Exception` générique quand l'appelant doit distinguer les cas.
- `catch` ciblé : intercepter les exceptions précises, pas `\Throwable` sauf frontière globale.
- Jamais d'opérateur `@` de suppression d'erreur dans le code PHP.
- `finally` uniquement pour le nettoyage (libération de verrou, rollback), jamais de `return` dedans.
- JSON : `json_decode(..., JSON_THROW_ON_ERROR)` systématique (déjà en place dans `config()`).

## 4. Accès base de données (HIGH)

- Toujours `db()->prepare(...)` puis `execute([...])` ; utiliser `PDO::FETCH_ASSOC` et le idiome `$q->fetch(PDO::FETCH_ASSOC) ?: null` pour les lectures unitaires.
- Transactions explicites (`beginTransaction()`/`commit()`/`rollBack()`) pour les écritures multi-étapes (ex. création de compte + lien Discord).
- Verrous (`FOR UPDATE`) quand une vérification-écriture doit être atomique face à la concurrence.
- Ne jamais révoquer le mode lecture seule de `fzzz` ; toute écriture métier va dans `uptep`.

## 5. Structure et lisibilité (HIGH)

- Une responsabilité par fonction ; nommer les fonctions par verbe d'action (`requireUser()`, `workspaceStart()`).
- Fichiers `public/*.php` : en-tête `<?php declare(strict_types=1); require '/home/uptep/private/app/bootstrap.php';` puis logique courte ; le HTML est produit via `app/view.php` (`workspaceStart()`/`workspaceEnd()`).
- Séparer clairement les contrôleurs d'API bot (`app/bot-*.php`, consommés par `public/bot-api.php`) des pages web.
- Commentaires rares et utiles uniquement ; pas de commentaires qui répètent le code. Pas de commentaires ajoutés systématiquement aux nouvelles fonctions.

## 6. Performance (MEDIUM)

- Fonctions natives de chaînes PHP 8 (`str_starts_with`, `str_ends_with`, `str_contains`) plutôt que regex pour les tests simples.
- `array_map`/`array_filter` avec `fn` plutôt que boucles manuelles quand c'est plus lisible.
- Pagination par `LIMIT`/`OFFSET` (ou cléset) sur les historiques ; ne jamais charger une table entière en mémoire.
- Mise en cache statique par requête pour la config (`static $config` dans `config()`), pas de relecture disque inutile.

## 7. Conventions spécifiques UPTEP

- **Identité Discord** : l'identité provient exclusivement de `users.discord_login_id`, jamais du champ de profil modifiable `game_player_id`.
- **Mode visualisation** (impersonation) : les écritures sont refusées avant les contrôleurs, connexions en lecture seule — préserver ce garde-fou.
- **API bot** (`/api/bot/v1/*`) : authentification par hash SHA-256 du secret, scopes dans `bot-api.json`, rate limiting Nginx ; ne jamais weaken ces contrôles.
- **Connexion Discord privée** (`/connexion`) : jetons 32 octets, SHA-256 stocké, 120 s, usage unique, consommation atomique sous verrou — ne pas modifier ces garanties.
- **Nouvelles migrations SQL** : fichiers `app/*.sql` idempotents quand possible, appliqués manuellement ; ne pas créer de migration automatique.

## Format de revue

Lors d'un audit, signaler les écarts sous la forme :

```
chemin/fichier.php:ligne - [catégorie] description du problème
```

Catégories : `type`, `sec`, `error`, `db`, `structure`, `perf`, `uptep`.

## Références

- Amont : [asyrafhussin/agent-skills — php-best-practices v2.2.0](https://github.com/asyrafhussin/agent-skills/tree/main/skills/php-best-practices) (MIT)
- [Manuel PHP](https://www.php.net/manual/fr/), [PSR-12](https://www.php-fig.org/psr/psr-12/), [PHP The Right Way](https://phptherightway.com/)
