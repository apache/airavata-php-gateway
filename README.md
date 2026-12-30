Apache Airavata PHP Gateway also known as PGA.

PGA is the current reference implementation of Apache Airavata. There is an active development effort to replace the reference implementation using a Django based portal. 


## Versions

PHP 8.3 and Laravel 13. The configuration is `app/config/pga_config.php`, made from `pga_config.php.template`. `.env` needs an `APP_KEY`.

## Run and test

```bash
docker compose up --build
```

The gateway answers on http://localhost:8080 with local fakes for Airavata, Keycloak and mail. The accounts are in `app/tests/fakes/accounts.php`.

| Test | Command |
|---|---|
| Who may read files, edit and submit forms | `docker compose run --rm tests` |
| Record every page before a change | `docker compose run --rm tests php app/tests/parity/run.php record` |
| Compare every page after it | `docker compose run --rm tests php app/tests/parity/run.php compare` |

## Deploy

Use the role `pga` in Airavata's `dev-tools/ansible`. Theme forms sent with POST need `@csrf`, see `public/themes/README`.

## Known faults

| Route | Fault |
|---|---|
| `admin/adduser`, `admin/add-role`, `admin/delete-role` | Call WSO2 IS, which Keycloak replaced |
| `admin/addgatewayadmin`, `sr/view` | Method or view is missing |
| `group/create`, on save | Calls the missing `GroupUtilities` |
| `datacat/*` | Needs a service on port 8000 of the host |
