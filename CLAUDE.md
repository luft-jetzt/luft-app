# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Luft.jetzt is a Symfony 8.0 (PHP 8.5) web application that aggregates and displays air quality / pollution data from multiple sources (German Umweltbundesamt, Sensor.Community/Luftdaten, NOAA, BfS). It uses PostgreSQL with PostGIS for geospatial queries, Elasticsearch for search, and Redis for caching.

## Common Commands

### Development Setup
```bash
docker-compose up -d              # Start PostgreSQL/PostGIS, Redis, Elasticsearch
composer install                  # Install PHP dependencies (runs cache:clear + assets:install)
npm install && npm run dev        # Install JS deps and build frontend assets
php bin/console doctrine:migrations:migrate  # Run database migrations
symfony serve                     # Start local Symfony web server
```

### Testing
```bash
vendor/bin/phpunit --testsuite="Project Test Suite"   # Unit tests (excludes Controller/)
vendor/bin/phpunit --testsuite="Integration"           # Integration tests (Controller/)
vendor/bin/phpunit tests/Air/SomeTest.php              # Run a single test file
vendor/bin/phpunit --filter testMethodName              # Run a single test method
# PostgisPersisterTest needs PostgreSQL (temporary tables only) and is skipped without this variable, also in CI:
TEST_POSTGRES_URL=pdo-pgsql://docker@127.0.0.1:25432/gis vendor/bin/phpunit tests/Air/DataPersister
```

### Static Analysis
```bash
vendor/bin/phpstan analyse --no-progress   # PHPStan level 5 (config: phpstan.neon)
```

### Frontend Build
```bash
npm run dev-server    # Webpack dev server with HMR
npm run watch         # Watch mode
npm run build         # Production build
```

## Architecture

### Domain Layer (`src/Air/`)

The core domain logic lives in `src/Air/` with these key subsystems:

- **Pollutant/** — Each pollutant (PM10, PM25, NO2, O3, SO2, CO, CO2, Temperature, UVIndex) implements `PollutantInterface` and is auto-registered via `PollutantCompilerPass`
- **Provider/** — Data source providers implement `ProviderInterface`, auto-registered via `ProviderCompilerPass`
- **AirQuality/** — Pollution levels (`PollutionLevelInterface`) and level colors (`LevelColorsInterface`) are auto-registered via their respective compiler passes
- **DataRetriever/** — `ChainedDataRetriever` chains multiple `DataRetrieverInterface` implementations (PostGIS, Adhoc)
- **DataPersister/** — `PersisterInterface` with `PostgisPersister` for writing data. Imports may resend overlapping periods:
  a value already stored for station, pollutant and time is kept, new ones are added. This works with or without the unique index
  `unique_station_pollutant_datetime` (whether production has it is unconfirmed)
- **PollutionDataFactory/** — Factory pattern creating pollution data ViewModels (API only)
- **History/** — Earlier values of a station for `/{stationCode}/history`
- **Analysis/** — Specialized analyses (Fireworks/New Year PM10, EU limit thresholds, Corona-era air quality)
- **Geocoding/** — Nominatim-based location lookup with Redis caching

### Auto-Registration Pattern

The `Kernel.php` registers four compiler passes that auto-collect tagged services. To add a new pollutant, provider, pollution level, or level color scheme, implement the corresponding interface — it will be tagged and collected automatically.

### Entities (`src/Entity/`)

Four main Doctrine entities, all PostGIS-enabled via `jsor/doctrine-postgis`:
- **Station** — Measurement stations with geographic coordinates (unique on `stationCode`)
- **City** — Cities with slug for URL routing
- **Data** — Individual pollution data points tied to stations
- **Network** — Station network metadata

Custom DBAL types in `src/DBAL/Types/`: `StationType`, `AreaType`, UTC datetime types.

### API (`src/Controller/Api/`)

REST API under `/api` with Swagger docs at `/api/doc` and OpenAPI JSON at `/api/doc.json`. Routes defined in XML files under `config/routing/` (numbered for load order: `1_static.xml` through `6_city.xml`).

**Note:** API mutation endpoints (PUT/POST/PATCH/DELETE below `/api`) require a shared bearer token, sent as `Authorization: Bearer <token>` and configured via the `LUFT_API_TOKEN` environment variable. Enforced centrally by `App\EventSubscriber\ApiWriteAuthenticationSubscriber` (fails closed when unset). Read endpoints stay public.

### Frontend

Webpack Encore. All public pages use one page scaffold, without Bootstrap or jQuery:

- `templates/Atmosphaere/base.html.twig` ("Himmel" in the colour of the current level, "Blatt" with the content),
  reusable parts in `_bausteine.html.twig`, text pages extend `text.html.twig`.
- `assets/scss/atmosphaere.scss`: all colours are custom properties, light and dark. The sky colours are repeated in
  `AtmosphaereTwigExtension::SKY_COLOR` for `theme-color`; a test keeps both in sync.
- `assets/js/atmosphaere.js` with modules for search, location, maps (Leaflet, loaded on demand) and time.

The verdict shown on HTML pages and on the map comes from `src/Air/Verdict/` (`AirVerdictFactory` documents the rules: no CO2, UV index or temperature,
25 km radius, one value per pollutant). `HighestLimit` adds the sixth LQI level ("sehr schlecht"). `MapStationFactory` asks
`AirVerdictFactory::createForStation()` for level and decisive pollutant, so `/api/map/stations.geojson` (only used by our own map)
matches the station pages. The rest of the API below `/api` keeps using `PollutionDataFactory` and `LevelCalculator` and ends at
level 5; uvindex.jetzt depends on it, so do not change it.

`/{stationCode}/history` (`src/Air/History/`, `HistoryChart.js`) shows earlier values: the highest per hour and
pollutant, at most 31 days, `from`/`until` as German calendar days. The page is always reachable; the flag
`station_history` only controls the link on the station page and is off.

The old Bootstrap layout is gone. Its npm packages (`bootstrap`, `chart.js`, `datatables.net-bs5`, `font-awesome`,
`leaflet-extra-markers`, `maplibre-gl` etc.) are still listed in `package.json` but no longer imported.

## Infrastructure

- **Database (local dev)**: PostgreSQL 15 + PostGIS 3.3 (port 25432 via Docker, DB: `gis`, user: `docker`)
- **Database (production, server2)**: the *native* PostgreSQL 17 cluster on `127.0.0.1:5432`,
  PostGIS 3.6.4 — DB `luft_jetzt_postgis`, role `luft_jetzt`, registered in Plesk under the
  luft.jetzt subscription. Note that `.env.local` also carries a MySQL `DATABASE_URL`
  (`luft_jetzt2`); the `DATABASE_*` variables are the PostGIS ones.
  **Since 08.09.2026 this cluster is shared**: `hitze_jetzt_postgis` and
  `waldbrand_jetzt_postgis` were moved into it out of their own Docker containers. So a restart,
  `pg_upgrade` or config change on that cluster now takes down hitze.jetzt and waldbrand.jetzt
  too, not just luft.jetzt. (Also in there: maps.jetzt, dronemaps, criticalmass, wahlatlas.)
- **Search**: Elasticsearch 7.17.2 (port 9200)
- **Cache**: Redis (port 6379)
- **Locale**: German (`de`), host: `luft.jetzt`

## CI/CD

GitHub Actions (`.github/workflows/`): PHPUnit and PHPStan run on push/PR to `main`. Both use PHP 8.5 with `--no-scripts` for composer install.

## Known Security Considerations

The following items are known and should be addressed when hardening for production:

- **API write authentication**: PUT/POST/PATCH/DELETE endpoints below `/api` require a shared bearer token (`LUFT_API_TOKEN`, enforced by `ApiWriteAuthenticationSubscriber`). A per-client token/full firewall is still worth considering.
- **CSRF protection disabled**: `csrf_protection` is commented out in `config/packages/framework.yaml`
- **No security headers**: CSP, HSTS, X-Frame-Options are not configured
- **No rate limiting** on API endpoints
- **Docker services** (Redis, Elasticsearch) run without authentication and with exposed ports
- **EntityMerger** uses reflection to merge all non-`@Ignore` properties — ensure sensitive fields are properly annotated
- **Twig `|raw` usage**: `unitHtml`, `shortNameHtml`, and `exceedanceJson` use `|raw` — these values must never contain user-controlled input
