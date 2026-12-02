# Integración continua (GitHub Actions)

El workflow `.github/workflows/tests.yml` se ejecuta en cada PR y en cada push a `main`.
Tiene seis checks independientes; la protección de rama de `main` exige que todos pasen
antes de poder fusionar un PR.

| Check | Qué comprueba | Equivalente en local |
| --- | --- | --- |
| `Estilo (Pint)` | Formato del código | `composer lint:check` |
| `Análisis estático (PHPStan)` | Tipos y errores (Larastan, nivel 7) | `composer types:check` |
| `Tests (SQLite)` | Tests Unit y Feature con SQLite en memoria | `php artisan test --exclude-group=concurrency` |
| `Concurrencia (MySQL)` | `tests/Concurrency` contra MySQL 8.4 | ver `docs/reservas.md` |
| `Concurrencia (MariaDB)` | `tests/Concurrency` contra MariaDB 11.4 | igual, con `DB_CONNECTION=mariadb` |
| `Concurrencia (PostgreSQL)` | `tests/Concurrency` contra PostgreSQL 17 | igual, con `DB_CONNECTION=pgsql` y puerto 5432 |

Las pruebas de concurrencia lanzan procesos PHP simultáneos contra una base real
`workspace_test`, que el propio job levanta como servicio. En MySQL y MariaDB el job activa
antes el contador `lock_deadlocks` de InnoDB, que la prueba necesita.

Hay un séptimo job, `Cobertura (SQLite)`, que repite los tests de `Tests (SQLite)` con pcov y deja
el porcentaje de cobertura en el resumen del job (pestaña *Summary* de la ejecución). Es
informativo: no está entre los checks obligatorios y no falla por un porcentaje. En local:
`php artisan test --exclude-group=concurrency --coverage` (necesita pcov o Xdebug).

`composer test` sigue sirviendo para pasar Pint, PHPStan y los tests de una vez en local.

## Protección de rama de `main`

En GitHub: *Settings → Branches → Branch protection rules* (regla para `main`) con
*Require status checks to pass before merging* y los seis checks de la tabla marcados.
