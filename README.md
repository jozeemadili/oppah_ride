# Oppah Ride

Ride-hailing (kama Bolt Tanzania): Laravel backend + admin portal, na Flutter apps mbili (Rider, Driver).
Plan kamili: [PLAN.md](PLAN.md).

## Domain: oppahride.co.tz

| Host | Kazi |
|---|---|
| `admin.oppahride.co.tz` | Admin portal (`APP_URL`) |
| `api.oppahride.co.tz` | API ya apps za Rider na Driver (imeandikwa ndani ya apps: isibadilishwe baada ya kuzitoa) |
| `oppahride.co.tz` | Website (baadaye) |

Zote zinaelekeza kwenye server moja ya Laravel, kila moja ikiwa na SSL (https).
App IDs: Android `tz.co.oppahride` (Rider) na `tz.co.oppahride.driver` (Driver), iOS `tz.co.oppahride`.

## Backend (Laravel 12)

Inahitaji: PHP 8.2+, Composer, MySQL (MAMP port 8889), Redis.

```bash
composer install
cp .env.example .env   # weka DB_*, ADMIN_EMAIL, ADMIN_PASSWORD
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=0.0.0.0 --port=8130
```

Kwa safari (Phase 3) zinahitajika pia hizi mbili, kila moja kwenye terminal yake:

```bash
php artisan reverb:start --port=8131   # WebSocket: ombi kwa dereva, gari kusogea, hali ya safari
```

```bash
php artisan queue:work                 # kufunga maombi yaliyoisha muda, kutafuta dereva tena
```

Hapa port 8080 inatumiwa na Jenkins, ndiyo maana Reverb iko 8131 (`REVERB_PORT`, `REVERB_SERVER_PORT`, `REVERB_PUBLIC_PORT` kwenye `.env`).
Hata Reverb ikizimwa, apps zinaendelea kufanya kazi kwa kuuliza server kila sekunde 5–6.
Production: Reverb nyuma ya nginx kwenye `wss://ws.oppahride.co.tz` (`REVERB_PUBLIC_HOST=ws.oppahride.co.tz`, `REVERB_PUBLIC_PORT=443`, `REVERB_PUBLIC_SCHEME=https`) na queue worker chini ya Supervisor.

- Admin portal: http://127.0.0.1:8130/login (admin wa kwanza anatoka `ADMIN_EMAIL` / `ADMIN_PASSWORD` kwenye `.env`)
- API: `GET /api/v1/ping`, `GET /api/v1/vehicle-categories`

## Mobile (Flutter) — `mobile/oppah_ride_app`

Codebase moja, apps mbili:

```bash
cd mobile/oppah_ride_app
flutter pub get
flutter run --flavor rider  -t lib/main_rider.dart  --dart-define=API_BASE=http://10.0.2.2:8130
flutter run --flavor driver -t lib/main_driver.dart --dart-define=API_BASE=http://10.0.2.2:8130
```

Bila `--dart-define=API_BASE=...` app inatumia `https://api.oppahride.co.tz`.
`10.0.2.2` ni kompyuta hii ikionekana kutoka Android emulator; kwa simu halisi tumia IP ya kompyuta kwenye Wi-Fi.
Debug builds pekee ndizo zinaruhusu `http://`.
iOS kwa sasa inaendesha rider app (`lib/main.dart`); schemes za iOS kwa driver zitawekwa baadaye.

Ramani: kwa majaribio app inatumia tiles za OpenStreetMap na backend inatumia Nominatim/OSRM za umma.
Kabla ya kuzindua: tumia mtoa huduma wa tiles (`--dart-define=TILE_URL=...`) na `MAPS_DRIVER=google` au server zako za Nominatim/OSRM.

Push notifications zinahitaji `google-services.json` (Firebase). Bila hiyo app inafanya kazi, ila haipokei push.
