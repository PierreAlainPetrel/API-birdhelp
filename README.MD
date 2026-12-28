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
