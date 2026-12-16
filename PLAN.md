# Oppah Ride — Plan ya Ride-Hailing App (kama Bolt Tanzania)

**Backend:** Laravel (template ya `sales_manager_portal`)
**Mobile:** Flutter (template ya `sales_manager_portal/mobile/oppah_app`)
**Folder:** `oppah_ride/` (backend) na `oppah_ride/mobile/oppah_ride_app/` (Flutter)
**Domain:** oppahride.co.tz (`admin.` portal, `api.` apps, website kwenye root) · **Brand:** jina Oppah Ride, logo ya Oppah (`public/assets/images/logo/oppah.png`, `mobile/oppah_ride_app/assets/logo.png`)

## Hali ya sasa
- ✅ **Phase 0 (Setup)** — imekamilika 2026-12-13. Angalia README.md jinsi ya kuendesha.
  - Laravel 12 + Livewire 3 + Sanctum + Reverb + Redis (predis), MySQL `oppah_ride_db` (MAMP, port 8889)
  - Admin portal: login na layout ya template (Viho admin), dashboard, menu ya Oppah Ride
  - Schema kamili ya msingi (migrations) + seeders (admin, aina 5 za usafiri, Dar es Salaam, bei za kuanzia)
  - Flutter: core ya oppah_app (api, session, theme, i18n, push, widgets), Android flavors `rider` / `driver`
- ✅ **Phase 1 (Auth & usajili wa madereva)** — imekamilika 2026-12-13
  - API: `auth/otp/request|verify` (SMS kwa Africa's Talking; `SMS_DRIVER=log` local), `me`, `logout`, `devices`
  - Token ya rider haifanyi kazi kwenye njia za driver (Sanctum abilities)
  - Dereva: taarifa → chombo → nyaraka (private disk) → kutuma maombi; admin anakubali / anarudisha / anasimamisha (SMS + push)
  - App: simu → OTP → jina (rider) → PIN/fingerprint → home; auto-lock; driver sign-up screens
  - Tests: `php artisan test` (14)
- ✅ **Phase 2 (Ramani & bei)** — imekamilika 2026-12-16
  - Ramani: `MAPS_DRIVER=osm` (Nominatim + OSRM, bure) au `google` (Places, Geocoding, Directions; `GOOGLE_MAPS_KEY`), majibu yanawekwa cache
  - API: `places/search`, `places/reverse`, `rider/places` (Nyumbani, Kazini...), `rider/fare-estimate` (njia + bei ya kila aina)
  - Bei: msingi + kwa km + kwa dakika, angalau kima cha chini, × surge, juu hadi TZS 100; mji (zone) kwa radius au polygon
  - Admin → Pricing: aina za usafiri, miji, bei za kila mji (na calculator ya mfano), surge ya muda; super_admin / operations pekee
  - App ya rider: ramani yenye pin ya kuchukuliwa katikati, GPS, "Unaenda wapi?", maeneo yaliyohifadhiwa, njia + bei za kila aina
  - Tests: 28
- ✅ **Phase 3 (Real-time & dispatch)** — imekamilika 2026-12-16
  - Reverb (WebSocket): channels `user.{id}` na `trip.{id}`, zinasainiwa kwa token ya app; apps pia zinauliza server kila sekunde 5–6 ikiwa WebSocket imekatika
  - Dispatch: ombi linaenda kwa dereva wa karibu zaidi wa aina sahihi (km 3 → 5 → 8), sekunde 15 kujibu, kisha anayefuata; baada ya dakika 2 "hakuna dereva"
  - Safari: searching → driver_assigned → driver_arrived → in_progress → completed (au cancelled); kila hatua kwa transaction na row lock, madereva wawili hawawezi kuchukua safari moja
  - Kughairi: rider bure kabla dereva hajafika, ada ya mji baada ya kufika; dereva akighairi, mfumo unatafuta dereva mwingine
  - Malipo taslimu: bei iliyotajwa mwanzo; kamisheni inaingia kwenye salio la dereva (deni kwa Oppah)
  - Nyota pande zote mbili; acceptance rate ya dereva
  - Admin → Trips: live map ya madereva na wanaosubiri, orodha na utafutaji, ukurasa wa safari (ramani, njia ya dereva, nani aliulizwa), kughairi safari (super_admin, operations, support)
  - App ya rider: kuomba, kutafuta dereva, gari kusogea live, kupiga simu, kughairi, nyota; inarudi kwenye safari app ikifunguliwa upya
  - App ya dereva: kuingia/kutoka kazini, GPS kila sekunde 5, ombi lenye countdown, Kubali/Kataa, Nimefika → Anza → Maliza, ramani ya Google kwa kuelekezwa, pokea taslimu, nyota
  - Tests: 41
  - Bado: location ya dereva app ikiwa background (foreground service ya Android), push ya ombi app ikiwa imefungwa
- **Malipo: cash pekee kwa sasa** (uamuzi 2026-12-16). Mobile money (M-Pesa, Mixx by Yas, Airtel Money, HaloPesa) na wallet zitakuja baadaye.
- ✅ **Phase 4 (Ndani ya safari)** — imekamilika 2026-12-16
  - ETA: dereva hadi kwa abiria, kisha hadi kituo/unakoenda; maps inaulizwa mara moja kila sekunde 30 kwa safari, katikati inahesabu kurudi nyuma
  - Chat ya abiria na dereva wakati wa safari (live + push), majibu ya haraka ("Nakuja", "Nimefika"...); admin anaona chat kwenye ukurasa wa safari
  - Vituo (stops) hadi 2: abiria anaviongeza kabla ya kuomba, bei inajumuisha; dereva anabonyeza "Nimefika kituoni"
  - Kubadilisha unakoenda (hadi mara 3): bei inahesabiwa upya kwa safari nzima, dereva anaambiwa
  - Risiti: mchanganuo wa bei (msingi, km, dakika, bei ya chini, surge, kuzungusha), SMS baada ya safari, skrini ya risiti kwenye app, PDF kwenye admin
  - Historia ya safari kwenye apps zote mbili (menyu → Safari zangu)
  - Location ya dereva inaendelea app ikiwa background (Android foreground service, app ya dereva peke yake)
  - Saa za mfumo sasa ni EAT (Africa/Dar_es_Salaam)
  - Tests: 46
  - Bado: kupiga simu bila kuonyesha namba (inahitaji namba ya sauti, mfano Africa's Talking Voice); iOS: target ya dereva yenye background location kabla ya App Store
- ✅ **Phase 5 (Fedha za cash)** — imekamilika 2026-12-16
  - Daftari (`ledger_entries`): kila mabadiliko ya salio la dereva/abiria ni mstari wenye salio baada yake (kamisheni, malipo, payout, ada ya kughairi, marekebisho)
  - Kamisheni ya kila safari ya cash inaingia kama deni la dereva
  - Ada ya kughairi: dereva aliyesubiri anaipata; abiria anaidaiwa na inalipwa taslimu kwenye safari inayofuata (abiria anaona kabla ya kuomba; dereva anaona kiasi cha kupokea; risiti/SMS/PDF zinaonyesha)
  - Kikomo cha deni (`DRIVER_DEBT_LIMIT`, default TZS 30,000): dereva anayefika hapo hapati safari na hawezi kuwa online hadi alipe; onyo kuanzia `DRIVER_DEBT_WARN` (20,000) kwa push
  - Admin → Finance (super_admin, finance): salio za madereva (tabs: wanadaiwa / wamefungiwa / tunawadai / wote), ukurasa wa dereva wenye historia, kurekodi malipo (cash ofisini, M-Pesa, Mixx, Airtel, HaloPesa, benki; reference ya mobile money ni lazima na haiwezi kurudiwa), payout, marekebisho (super_admin peke yake, sababu lazima); orodha ya malipo yaliyopokelewa
  - Admin → Reports: mapato kwa siku / aina ya chombo / mji, mapato ya madereva; zote zina download ya Excel (CSV)
  - Dashboard: kamisheni ya leo, jumla ya madeni
  - App ya dereva: skrini ya Mapato (leo, wiki, deni, jinsi ya kulipa, historia), bango la deni kwenye home
  - Tests: 51
  - Baadaye: mobile money (aggregator), wallet, payouts kwa simu, malipo ya deni ndani ya app

---

## 1. Tunachorithi kutoka kwenye templates

### Backend — `sales_manager_portal`
| Kitu | Tunavyotumia kwenye Oppah Ride |
|---|---|
| Admin layout (`resources/views/layouts/admin`, sidebar, ui-kits) + Livewire + PowerGrid | Admin portal ya Oppah Ride (drivers, trips, pricing, payouts, reports) |
| Sanctum + `api/app/v1` prefix + middleware ya role (`app.user`) | `api/rider/v1` na `api/driver/v1`, kila moja na middleware yake |
| `app/Services/*` (business logic nje ya controllers) | `TripService`, `DispatchService`, `FareService`, `WalletService`, `PayoutService` |
| `app/Services/Push` (Fcm, Notifier) | Push za trip (dereva amekubali, amefika, safari imeisha) |
| `africastalking` | OTP ya SMS kwa login ya namba ya simu |
| `dompdf`, `maatwebsite/excel`, `simple-qrcode` | Risiti za safari, reports za Excel, QR ya referral |

**Tutakachobadilisha:** Oppah Ride itakuwa na **migrations kamili** tangu siku ya kwanza (sales manager haina — database ndiyo source of truth pale). Ride-hailing inahitaji schema iliyo kwenye code.

### Mobile — `oppah_app`
| Kitu | Tunavyotumia |
|---|---|
| `api.dart` (ApiException, Bearer token, upload) | Sawa, tunaongeza WebSocket client |
| `session.dart` (secure storage, PIN/fingerprint, auto-lock) | Sawa kwa rider na driver |
| `theme.dart` (Outfit + Karla, kadi nyeupe, vitufe 52px) | Tunabadilisha rangi kuwa za brand ya Oppah Ride |
| `i18n.dart` (Kiswahili/English) + `language_screen` | Sawa |
| `push.dart` (firebase_messaging + local notifications) | Sawa, pamoja na sauti ya "ombi jipya la safari" kwa dereva |
| `flutter_map` + `latlong2` | Ramani (angalia uamuzi #2 hapa chini) |
| `widgets/` (pin_pad, skeleton, avatar, common) | Sawa |
| Flow: language → login → PIN → home | Rider: language → simu + OTP → home. Driver: + usajili/KYC → kusubiri approval |

---

## 2. Muundo wa mfumo

```
┌──────────────┐    ┌──────────────┐    ┌───────────────────┐
│ Oppah Ride Rider   │    │ Oppah Ride Driver  │    │ Admin Portal (web)│
│ (Flutter)    │    │ (Flutter)    │    │ Laravel+Livewire  │
└──────┬───────┘    └──────┬───────┘    └─────────┬─────────┘
       │ REST + WebSocket  │ REST + WebSocket + GPS│
       └─────────┬─────────┴───────────────────────┘
          ┌──────▼──────────────────────────┐
          │ Laravel API (Sanctum)           │
          │ Reverb (WebSockets) · Queues    │
          ├──────────┬──────────┬───────────┤
          │ MySQL    │ Redis    │ FCM / SMS │
          │          │ (GEO +   │ Maps API  │
          │          │  queues) │ Payments  │
          └──────────┴──────────┴───────────┘
```

- **Flutter:** codebase moja, **flavors mbili** (`rider`, `driver`) — zinashare `api.dart`, `session.dart`, `theme.dart`, `i18n.dart`, widgets. APK/App Store listings mbili tofauti (kama Bolt).
- **Real-time:** Laravel Reverb (WebSockets) kwa location ya dereva na status ya trip. Template ya sasa haina hii (`BROADCAST_DRIVER=log`), ni sehemu mpya.
- **Location za madereva:** Redis GEO (`GEOADD` / `GEOSEARCH`) — haraka kuliko kuquery MySQL kila sekunde.
- **Queues:** Redis + Horizon/`queue:work` (dispatch timeouts, push, payouts). Template inatumia `sync`, hapa haitoshi.

---

## 3. Features (kama Bolt Tanzania)

### Rider app
- Login kwa namba ya simu + OTP, profile, PIN/fingerprint
- Ramani: pickup (GPS/pin), destination, search ya maeneo, saved places (Nyumbani, Kazini)
- Aina za usafiri: **Boda**, **Bajaji**, **Lite/Economy**, **Comfort**, **XL** — kila moja na bei ya makadirio kabla ya kuomba
- Kuomba safari → kutafuta dereva → dereva amekubali (jina, picha, gari, plate, rating) → kumfuatilia live kwenye ramani → ETA
- Stops nyingi, kubadilisha destination ndani ya safari
- Kuratibu safari (scheduled rides)
- Kuagiza safari kwa ajili ya mtu mwingine
- Malipo: **Cash**, **Mobile money** (M-Pesa, Mixx by Yas, Airtel Money, HaloPesa), **Wallet ya Oppah Ride**
- Promo codes, referral
- Chat na simu kwa dereva (namba imefichwa — masked calling au in-app call)
- Usalama: SOS, kushare safari live, trusted contacts
- Rating + tip kwa dereva, risiti (PDF/SMS)
- Historia ya safari, kuripoti tatizo / lost items
- Kughairi safari (na cancellation fee kulingana na sheria)
- Notifications, Kiswahili/English

### Driver app
- Usajili: taarifa binafsi, leseni, NIDA, picha, gari (plate, model, rangi, mwaka), insurance, LATRA sticker/permit
- Status ya approval (pending / approved / rejected na sababu)
- Online/Offline toggle; GPS inatumwa kila sekunde 3–5 ikiwa online (background location)
- Ombi la safari: sauti + countdown (sekunde ~15) → Kubali/Kataa
- Navigation (fungua Google Maps/Waze) pickup → destination
- Hatua: Nimefika → Anza safari → Maliza safari → Kusanya cash/thibitisha malipo
- Earnings: leo, wiki, kwa safari; commission ya Oppah Ride; balance
- Payouts kwenda mobile money; deni la commission kwa safari za cash (akaunti inafungwa deni likizidi limit)
- Heatmap ya maeneo yenye mahitaji, surge zones
- Rating ya abiria, historia, SOS, support

### Admin portal (template ya sales manager)
- Dashboard: safari za leo, mapato, madereva online (ramani live), cancellations
- Madereva: maombi mapya, kukagua nyaraka, approve/reject, suspend
- Abiria: orodha, block, historia
- Safari: zote, live, details (njia kwenye ramani, timeline ya status), refunds
- Pricing: vehicle categories, base fare, kwa km, kwa dakika, minimum fare, cancellation fee, commission % — **kwa kila mji/zone** (Dar, Arusha, Mwanza, Dodoma…)
- Surge: manual multiplier kwa zone + auto (demand/supply)
- Promo codes na referral campaigns
- Payments: transactions za mobile money, wallets, payouts za madereva, madeni ya commission
- Support tickets, SOS alerts
- Reports (Excel/PDF), notifications kwa wote (broadcast)
- Roles: Super Admin, Operations, Finance, Support

---

## 4. Data model (migrations)

| Table | Muhimu |
|---|---|
| `users` | phone (unique), name, email, role (`rider`/`driver`/`admin`), status |
| `otp_codes` | phone, code (hashed), expires_at, attempts |
| `rider_profiles` | user_id, rating_avg, wallet_id, default_payment |
| `driver_profiles` | user_id, status (pending/approved/suspended), licence_no, nida_no, rating_avg, is_online, current_vehicle_id |
| `driver_documents` | driver_id, type, file, status, reviewed_by, notes |
| `vehicles` | driver_id, category_id, plate, make, model, colour, year, latra_no |
| `cities` / `zones` | jina, polygon (geojson), timezone |
| `vehicle_categories` | jina (Boda, Bajaji, Lite, Comfort, XL), icon, seats |
| `fare_rules` | zone_id, category_id, base, per_km, per_min, minimum, cancel_fee, commission_pct |
| `surge_rules` | zone_id, multiplier, starts_at, ends_at, auto |
| `trips` | rider_id, driver_id, category_id, status, pickup/dropoff (lat,lng,address), estimated_fare, final_fare, distance_m, duration_s, surge, payment_method, scheduled_at, timestamps za kila hatua |
| `trip_stops` | trip_id, order, lat, lng, address |
| `trip_offers` | trip_id, driver_id, status (sent/accepted/declined/expired), sent_at |
| `trip_locations` | trip_id, lat, lng, recorded_at (njia halisi kwa fare na disputes) |
| `ratings` | trip_id, from_user, to_user, stars, comment |
| `wallets` / `wallet_transactions` | balance, ledger (double-entry: kila pesa ina debit na credit) |
| `payments` | trip_id, provider, reference, amount, status, callback payload |
| `payouts` | driver_id, amount, method, status |
| `promo_codes` / `promo_redemptions` | |
| `saved_places`, `trusted_contacts`, `sos_alerts`, `support_tickets`, `devices` (FCM), `notifications` | |

### Trip state machine
```
requested → searching → driver_assigned → driver_arrived → in_progress → completed
       └──────────┴────────────┴─────────────→ cancelled (by rider / driver / system)
searching → no_driver_found (timeout)
```
Kila mabadiliko yanapita `TripService` pekee (database transaction + lock), yanatuma event kwa Reverb na push.

---

## 5. Dispatch (kumpata dereva)

1. Rider anaomba → `FareService` inahesabu makadirio (Maps API: umbali + muda) × surge.
2. `DispatchService`: `GEOSEARCH` madereva online wa category hiyo ndani ya km 3 (kisha 5, 8) wasio kwenye safari.
3. Panga kwa ETA/umbali + rating + acceptance rate.
4. Tuma offer kwa dereva mmoja kwa wakati (sekunde 15); akikataa/asipojibu → anayefuata. Job ya queue inashughulikia timeouts.
5. Akikubali → lock ya trip (`SELECT … FOR UPDATE`) ili madereva wawili wasikubali safari moja.
6. Baada ya ~dakika 2 bila dereva → `no_driver_found`.

---

## 6. API (mfano)

```
POST api/auth/otp/request        POST api/auth/otp/verify
GET  api/rider/v1/categories     POST api/rider/v1/fare-estimate
POST api/rider/v1/trips          GET  api/rider/v1/trips/{id}
POST api/rider/v1/trips/{id}/cancel   POST api/rider/v1/trips/{id}/rate
GET  api/rider/v1/wallet         POST api/rider/v1/wallet/topup
POST api/driver/v1/register      POST api/driver/v1/documents
POST api/driver/v1/online        POST api/driver/v1/location
POST api/driver/v1/offers/{id}/accept|decline
POST api/driver/v1/trips/{id}/arrived|start|complete
GET  api/driver/v1/earnings      POST api/driver/v1/payouts
POST api/payments/callback/{provider}
```
WebSocket channels: `private-trip.{id}`, `private-driver.{id}`, `private-rider.{id}`.

---

## 7. Phases

| # | Phase | Kazi | Matokeo |
|---|---|---|---|
| 0 | Setup | Laravel mpya + kunakili admin layout/assets/helpers kutoka sales manager; Flutter mpya + kunakili core ya oppah_app; flavors rider/driver; git; `.env` | Projects zinaanza, login ya admin inafanya kazi |
| 1 | Auth & watumiaji | OTP (Africa's Talking), Sanctum, roles, profiles, usajili wa dereva + nyaraka, approval kwenye admin | Rider anaingia; dereva anajisajili, admin anamkubali |
| 2 | Ramani & bei | Maps (search, geocoding, routes), categories, zones, fare_rules, makadirio ya bei | Rider anaona bei ya kila category |
| 3 | Real-time & dispatch | Reverb, Redis GEO, location ya dereva, DispatchService, trip state machine, offers + timeouts | Safari kamili ya **cash** kutoka mwanzo hadi mwisho |
| 4 | Ndani ya safari | Live tracking, ETA, chat, kupiga simu, stops, cancel + fees, rating, risiti | Uzoefu kamili wa safari |
| 5 | Malipo | **Sasa:** commission, madeni ya cash, Finance kwenye admin. **Baadaye:** aggregator ya mobile money, wallet ledger, payouts | Mapato na madeni ya dereva yanadhibitiwa (cash) |
| 6 | Admin portal kamili | Dashboard live, trips, pricing/surge, promos, finance, support, reports | Operations zinaendeshwa kutoka portal |
| 7 | Usalama & ziada | SOS, share trip, trusted contacts, scheduled rides, ride kwa mtu mwingine, promo/referral, heatmap, auto surge | Feature parity na Bolt |
| 8 | Testing & release | Feature tests za TripService/Dispatch/Fare, load test ya location, pilot na madereva wachache (Dar), Play Store / App Store | Launch |

**MVP = Phase 0–5 ✅** (Boda + Bajaji + Lite, Dar es Salaam, **cash pekee**; mobile money baada ya launch).

---

## 8. Maamuzi yanayohitajika kabla ya kuanza

1. **Toleo la Laravel.** Sales manager iko Laravel 9 + Livewire 2. *Pendekezo:* Laravel 12 + Livewire 3 kwa Oppah Ride, tukinakili admin layout/Blade/assets za template (muonekano unabaki ule ule). Reverb inahitaji Laravel 11+.
2. **Ramani.** Google Maps Platform (Places, Directions, Distance Matrix — data nzuri ya Tanzania, ina gharama) **au** OpenStreetMap + `flutter_map` kama template (bure, lakini search ya maeneo ni dhaifu TZ). *Pendekezo:* Google kwa search/routing, `flutter_map` au `google_maps_flutter` kwa kuonyesha.
3. **Payment aggregator.** Selcom, AzamPay, ClickPesa, au Pesapal — moja inayounga mkono mitandao yote. Inahitaji akaunti ya biashara.
4. **Rider na driver:** codebase moja na flavors mbili (pendekezo) au projects mbili tofauti.
5. **Brand.** Jina "Oppah Ride", rangi na logo. Muonekano utafuata template ya Oppah lakini usiige branding ya Bolt (jina, logo, rangi ya kijani ya Bolt).
6. **Kisheria.** LATRA (leseni ya online transport platform na sheria za bei), TCRA, data protection (PDPA 2022) — kuanza mapema kwa sababu zinachukua muda.
7. **Hosting.** Server yenye Redis + Reverb (VPS/AWS), si shared hosting.

---

## 9. Hatari kubwa
- **Background location ya dereva** (Android battery optimization, iOS permissions) — itest mapema kwenye simu halisi.
- **Race conditions** kwenye dispatch — locks + tests.
- **Gharama za Maps API** — cache ya geocoding, debounce ya search.
- **Callbacks za mobile money** — idempotency (reference moja = malipo moja), reconciliation ya kila siku.
- **Fraud** — fake GPS, akaunti bandia za madereva, promo abuse.
