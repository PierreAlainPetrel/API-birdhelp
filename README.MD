# API Bird Help

API utilisée par l'application mobile [birdhelp](https://github.com/PierreAlainPetrel/birdhelp)
pour signaler et retrouver les animaux en difficulté. Symfony 5.4 et PostgreSQL.

> **Ne pas mettre en ligne en l'état.** L'API n'a pas d'authentification :
> l'utilisateur est identifié par l'email qu'il déclare. Elle doit être
> remplacée par Supabase.

## Lancer en local

Renseigner `DATABASE_URL` dans un fichier `.env.local`, puis :

```bash
composer install
php bin/console doctrine:database:create
php bin/console doctrine:schema:create
php bin/console doctrine:fixtures:load
php -S 0.0.0.0:8000 public/index.php
```

Utiliser `schema:create` et non les migrations : leur historique ne permet pas
de recréer la base depuis zéro.

## Remplacement par Supabase

`supabase/migrations/` contient le schéma, les règles d'accès, la recherche par
rayon et le stockage des photos. Pour vérifier les règles sur un PostgreSQL
local avec PostGIS, sans projet Supabase :

```bash
createdb birdhelp_test
psql -d birdhelp_test -f supabase/tests/local_stub.sql
psql -d birdhelp_test -1 -f supabase/migrations/20261228194358_birdhelp_schema.sql
psql -d birdhelp_test -f supabase/tests/access_test.sql
```
