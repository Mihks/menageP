# MenageP

Application web de gestion de pressing : commandes, services, utilisateurs, import comptable multi-formats et tableau de bord.

## Fonctionnalités

- Gestion des commandes (ajout, édition, statut, suppression, facture).
- Gestion des services et des utilisateurs (administrateur uniquement).
- Import de fichiers avec aperçu avant enregistrement :
  Excel (`.xlsx`/`.xlsm`), CSV/TSV, XML, PDF, DOCX, JSON et TXT.
- Tableau de bord : ventes importées (`accounting_sales`), ventes payées/en attente,
  sorties de caisse, graphiques, top clients, filtres, export CSV.
- Synchronisation locale ↔ site distant avec jeton dédié.

## Installation

1. Placer le projet dans le dossier web d’XAMPP, par exemple `C:\xampp\htdocs\menageP`.
2. PHP 8+ avec l’extension **SQLite3 / PDO_SQLite** activée. L’extension `zip` n’est pas nécessaire : la lecture des `.xlsx`/`.docx` est faite en PHP pur.
3. La base est fournie dans `database/lavage_sqlite_fusionnee_completee.db`. La connexion est définie dans `database/database.php`.
4. Ouvrir `http://localhost/menageP/index.php`.

## Configuration de la synchronisation

Le secret de synchronisation n’est pas versionné.

- Copier `config_sync.local.php.example` vers `config_sync.local.php` avec :

```php
<?php
define('MP_SYNC_TOKEN', 'votre_token_long_et_aleatoire');
```

- Ou définir la variable d’environnement `MP_SYNC_TOKEN` sur le serveur.
- Le même token doit être renseigné sur le serveur distant, sinon les appels serveur-à-serveur sont refusés.

`config_sync.local.php` est volontairement ignoré par Git.

## Sécurité

- Session serveur, contrôle d’accès admin, protection CSRF (`X-CSRF-Token`).
- Aucun mot de passe n’est exposé côté client ni stocké dans `localStorage`.
- Validation des dates, des tours et des fichiers (type MIME réel).

## Liens

- Archive d’origine : https://drive.google.com/file/d/1PRrbhtopsuNS6ZX1u1_5wu9ZHugBpiJS/view?usp=sharing
