# MOVO — Analysis, Architecture & Roadmap (v0.1 · 2026-11-19)

## Context

You asked for a full analysis of the MOVO brief before any code is written. MOVO is a multi-tenant fleet and travel business SaaS. Wenza Holidays is the first tenant. The project folder `c:\wamp64\www\projects\movo` is empty and is not a git repository. I inspected the laptop read-only. Nothing was installed or changed. This document covers the 17 deliverables in §23 of the brief. **v0.2** adds your feedback: one Tata Winger, own use first, module-by-module go-live, free hosting. Approving it means:
- I start **T1 (repo/tooling)** and the **R0 server script**.
- You sign up for Oracle Cloud, buy the domain and work through the GPS discovery checklist.
- I stop for your review after each task group.

**Facts found on your machine (they change some brief assumptions):**

| Item | Found | Consequence |
|---|---|---|
| Database | **MariaDB 11.5.2 on port 3307** (WAMP's MySQL 9.1 entry has an empty `bin\mysql`, so MySQL is not installed) | Use MariaDB for dev and prod. Do not install MySQL. |
| PHP | Apache and the `php` on PATH are **7.4.33** (Yii). 8.3.14 and 8.4.0 are installed but unused | Laravel 13 needs PHP ≥ 8.3. Use 8.3.14 through a **workspace-scoped PATH** only. |
| Composer | Installed. Runs on PATH PHP 7.4 | Run Composer from the PHP 8.3 workspace terminal. |
| Node 22, Git, Python 3.13 | Installed | Use Node only for the Vite/SCSS build. No Node runtime service. |
| Flutter, JDK, Android SDK | Not installed | Install in Phase 3/4, not now. |
| RAM | 1 × 8 GB DDR4-3200 (Samsung M471A1K43EB1-CWE). **2 slots, 1 free**, max 64 GB. ~0.7 GB free while VS Code + Claude run | Biggest hardware risk. See §5. |
| Disk | 219 GB free | Enough. |
| Folder | Inside Apache's docroot `c:\wamp64\www` | Apache (PHP 7.4) could serve `.env`. Block it with a root `.htaccess`. |

**Assumptions (correct me where wrong):** India-only at first: INR, Asia/Kolkata, FY April–March. Wenza is GST-registered, has about 5–30 vehicles, and mixes owned with hired/attached vehicles. One developer (you) plus an AI assistant, about 20–25 h/week. Pilot hosting budget under ₹5,000/month.

---

## Key recommendations (where I sharpen or change the brief)

1. **Build the double-entry ledger core in Phase 1**, not a simple income/expense tracker. The core is 3 tables and 1 posting service. The Phase 1 screens post journals behind the scenes, so Phase 2 adds screens and reports without migrating data.
2. **A trip ("duty") = exactly one vehicle + one driver + one time span.** A booking groups duties. A vehicle or driver change closes the current duty and opens a new one. This keeps profit, km and audit history simple.
3. **Derive Available, Booked and On trip from duties. Do not store them.** Store only the lifecycle state (active/inactive/sold) and an open maintenance job. One source of truth.
4. **Phase 1 drivers use mobile-web pages** (responsive Livewire, camera capture through `<input capture>`). Flutter starts when native background GPS becomes necessary (Phase 3/4). This avoids building two UIs early.
5. **Traccar is the telemetry engine.** It runs on a small cloud VPS, never on the laptop. Phones report to Traccar too: first through the free *Traccar Client* app (zero code), later through the MOVO app. Laravel stores only business facts.
6. **Money is `BIGINT` minor units (paise).** It needs no bcmath and has no float errors.
7. **MariaDB everywhere:** 11.5 locally (already running), 11.4 LTS in production. Pin collation `utf8mb4_unicode_ci`.
8. **Reports are reusable query classes.** MOVO AI (Phase 5) calls the same classes as tools, so AI numbers equal report numbers by construction. No text-to-SQL.
9. **Use the first-party `laravel/ai` SDK.** It is provider-agnostic: OpenAI, Anthropic, Gemini and others. Pick the provider by an evaluation on real questions, not up front.
10. **First milestone = Fleet register + compliance reminders, live for Wenza.** It proves tenancy, permissions, files, scheduler, notifications and the design system. It delivers real value (insurance, permit and fitness expiries) before bookings exist.
11. **Run a trademark and domain check on "MOVO" before logo work.** The name is crowded (camera accessories, scooters, apps).
12. **Add one 8 GB DDR4-3200 SO-DIMM**, the same part number, for 16 GB dual-channel. It costs about ₹2–3k and is the highest-value purchase in this plan.

---

## v0.2 — Changes after your feedback (one vehicle, own use, free hosting)

**What changed:**
- Wenza runs **one Tata Winger** (9 passengers + driver).
- MOVO is built for your own use first. Each module goes live as soon as it works, and requirements will change through daily use. Other customers come after some months.
- Hosting must be free or near-free, with your own domain.
- The architecture stays the same. Multi-tenancy stays, because it costs little now and would be costly to add later. What changes is the **release order**, the **GPS approach** and the **hosting**.

### Revised release order (each release goes live on the server, then real use drives changes)

| Release | What goes live | MOVO code needed |
|---|---|---|
| **R0** (week 1–2) | Free server + domain + **Traccar** + Traccar Client on the driver's phone **and** the head unit. Live tracking and route history for the Winger in Traccar's own web UI. The GPS discovery checklist (below) runs in parallel. | **None** |
| **R1** | Foundation + Fleet & compliance (Milestone 1, §17) | Yes |
| **R2** | Bookings, quotes, duties, duty slip, driver mobile-web flow, expenses | Yes |
| **R3** | Money core: ledger, advances/receipts, invoices, driver settlement, duty profit | Yes |
| **R4** | GPS inside MOVO: live map, duty GPS km vs odometer, unauthorised-movement alert | Yes |
| **R5** | Dashboard + reports, maintenance and service reminders | Yes |
| Later | Full accounting (P2) → Flutter driver app + head-unit agent (P4) → AI (P5) → SaaS features (P6) | Yes |

**How it works day to day:** change requests go into GitHub Issues (free). Every merge to `main` deploys automatically (below), so a finished module is live the same day.

### GPS for the Winger — four possible sources, used together

| Source | What it gives | Effort | Notes |
|---|---|---|---|
| **1. Factory/"company-fitted" unit** | Location, maybe engine data | Discovery only | Tata's Fleet Edge platform uses an AIS-140-compliant telematics unit. A 2020 Tata note mentions APIs for third parties, but I found **no public developer API**. If instead it is a dealer-fitted AIS-140 device for the permit, it reports to government servers, and some vendors offer owner APIs or an extra server IP. **Never change an AIS-140 device's configuration**: it can breach permit conditions. |
| **2. Driver's phone** | Location, speed, during duty only | Zero code now (Traccar Client); MOVO app later | It depends on the driver and the phone's battery settings. Consent and an "on duty only" rule apply. |
| **3. Android head unit** (your fixed in-dash Android) | Location whenever the vehicle is on, plus engine data via OBD | Zero code to test; small app later | **Best vehicle-tied source you already own.** See the table below. |
| **4. Dedicated tracker** (optional, later) | Location, wired ignition, backup battery | ~₹3.7k + SIM | Example: Teltonika **FMC920 (4G)**, dealer listings around ₹3,700. Avoid 2G models such as the FMB920 because of 2G phase-out. Buy only if sources 1–3 prove unreliable. |

**What an Android head unit can provide** (from research; your unit must be tested):

| Data | Available? | How | Reliability |
|---|---|---|---|
| Location, speed, heading | Yes, if a GPS antenna is connected | Android location | Good |
| Ignition on/off | Indirectly | The unit boots or wakes on ACC power; an app autostarts on boot/wake | **Must test.** Many units *sleep* instead of shutting down. Some cannot run background services. One Traccar forum report says updates stopped after ~35 min on a head unit. |
| Internet | Only with a 4G SIM slot or Wi-Fi | Data SIM | Depends on plan and coverage |
| Engine RPM, coolant temp, load, battery voltage, fault codes | Yes, through a **Bluetooth ELM327 OBD dongle** (~₹300–800) | Standard OBD-II PIDs. BS6 vehicles have an OBD port. | Good for standard PIDs |
| Fuel level | Maybe | PID `0x2F`, often unsupported on Indian diesels | Unknown until tested |
| Odometer | Maybe | Newer PID `0xA6`, or a Tata-specific PID | Unknown. **The photo odometer stays the billing truth.** |
| Doors, seatbelt, reverse | Unlikely | Needs a CAN decoder box made for that model; the Winger is rarely supported | Low |
| Road/cabin camera | If a USB/AHD camera is fitted | Dashcam app | Future feature; needs a privacy policy |
| Harsh braking/acceleration | Estimate only | Accelerometer or GPS speed change | Estimated |

Plan for the head unit:
- **Step A (R0, no code):** install Traccar Client on the head unit, set it to autostart and point it at our Traccar server. Check that it resumes after sleep and tracks for a full day.
- **Step B (test, no code):** plug in an ELM327 and run a free OBD app (Car Scanner / Torque Lite). Record which PIDs the Winger answers.
- **Step C (P4, only if A and B work):** a small **MOVO Vehicle Agent** app. It reads GPS + OBD, buffers offline and sends to Traccar with OBD values as extra attributes (verify that Traccar keeps extra OsmAnd parameters).
- **Cautions:** a cheap ELM327 left plugged in can drain the battery while parked, so choose one with auto-sleep. The app sends **read-only** OBD commands, never "clear codes".

**Source priority in MOVO:** each vehicle has several Traccar devices: phone, head unit, factory/AIS unit if it has an API, tracker if bought. The vehicle has one *primary* tracking source. The live map shows the freshest primary position and keeps the others as backup. Billing km always comes from the photo odometer, with GPS km shown alongside for checking.

**GPS discovery checklist (your physical/admin tasks, no code):**
1. Find what is fitted. Check the permit/RC file for a VLTD/AIS-140 fitment certificate (vendor, IMEI). Check whether you received a **Tata Fleet Edge** login when you bought the vehicle. Ask the Tata dealer whether this Winger has a Fleet Edge unit, whether its subscription is active, and whether **owner API or data export** exists.
2. If it is an AIS-140 vendor device, ask the vendor for an owner API or a secondary-server option, in writing.
3. Head unit: Settings → About gives the Android version and chipset. Check whether a GPS antenna is connected, whether there is a SIM slot, and whether it sleeps or shuts down at ignition off.
4. Buy an ELM327 Bluetooth dongle with auto-sleep. Run the free OBD app and send me the supported-PID list.
5. If the head unit has a SIM slot, get the cheapest data SIM.

### Free / near-free hosting

- **Primary: Oracle Cloud Always Free.**
  - One **Ampere A1 ARM VM**. 2026 reports conflict: either 4 OCPU / 24 GB, or a cut to 2 OCPU / 12 GB. Even 12 GB is plenty.
  - Ubuntu 24.04 LTS, running nginx + PHP-FPM 8.3 + MariaDB 11.4 + **Traccar (Java 17)** + queue worker + cron.
  - **Choose Mumbai or Hyderabad as the home region at signup.** Always Free resources exist only in the home region, and the region cannot be changed later.
  - Traccar gets its own database and process on the same VM. That is fine at 1–5 vehicles. It moves to its own VM when other customers arrive.
- **Oracle risks and mitigations:**
  - ARM "out of capacity" errors when creating the VM: retry or try another availability domain.
  - **Idle reclamation.** Oracle may reclaim Always Free VMs that stay idle for 7 days. Our app is mostly idle. Upgrading the account to Pay-As-You-Go keeps Always Free usage free and is reported to stop reclamation (verify). Set a ₹100 budget alert.
  - Account problems. Mitigation: **nightly off-Oracle backups** + a `deploy/provision.sh` script, so a rebuild on any ₹400–600/month VPS takes under an hour.
- **Rejected:**
  - Google Cloud's free e2-micro: 1 GB RAM and US regions only. Too small for Traccar + MariaDB, and slow from Kerala.
  - Free shared PHP hosts: no Java, no daemons.
- **Free extras:**
  - Cloudflare DNS + TLS. The HTTPS hostnames go through the Cloudflare proxy. Device TCP ports use a DNS-only record such as `gps.`.
  - **Cloudflare R2** (10 GB free) for encrypted backups.
  - **Brevo** free tier (300 emails/day) for reminder emails.
  - **Sentry** free tier, **UptimeRobot** free, **GitHub** free private repo + Actions.
  - **Leaflet + OpenStreetMap tiles** for the map. This light internal use fits OSM's tile policy. Google Places only if address autocomplete is needed, within its free caps.
- **Only real cost:** the domain (~₹700–1,200/year). AI API costs start only in P5.
- **Deploys (free):** GitHub Actions on push to `main`. Build the assets in CI, then over SSH: `git pull` → `composer install --no-dev` → `php artisan migrate --force` → `php artisan optimize` → restart the queue worker. Migrations must be backward-compatible (add a column, backfill, drop later), because live data is real.
- **Later:** when other customers come (the "Google self panel" you mentioned, presumably Google Cloud or a hosting panel), the same provisioning script and backups move the app.

---

## 1. Understanding and commercial potential

**What MOVO is:** an operating system for small and mid-sized Indian vehicle businesses. Travel agencies run their own and hired vehicles. Tourist-taxi operators and owner-drivers run 1–20 vehicles. Rental and logistics come later. Today they run on WhatsApp, Excel, Tally and a separate GPS vendor app. None of these connects a duty slip to GPS km, to driver cash and to the books.

**Wedge:** *true trip-level and vehicle-level profit.* That means revenue from invoices, costs from approved expenses and fuel, and km from photo-backed odometer readings checked against GPS. Owners do not get this today.

**Revenue model (validate with 5–10 operators):** price per active vehicle per month, with plan tiers (Core / +GPS / +AI). GPS hardware and installation can be an optional add-on, but it brings a support burden. The price point is unvalidated. Indian SMBs are price-sensitive.

**Commercial risks:** heavy support in the SMB segment, hardware logistics, and overfitting to Wenza. Mitigation for overfitting: every Wenza behaviour must be an org setting or rate card. Add a second friendly operator as a pilot before launch.

---

## 2. Functional requirements breakdown

| Module | Essential (phase) | Later | Optional extension |
|---|---|---|---|
| Tenancy & orgs | orgs, branches, memberships, org switch, settings (P0–1) | plans, limits, billing (P6) | branch-level books |
| Identity & RBAC | email/phone + password, reset, roles, permissions, invites, sessions, audit (P1) | phone OTP, Google sign-in (P6) | SSO |
| Vehicles | register, docs, photos, odometer ledger, derived status, ownership type (P1) | loans/EMI, depreciation (P2), devices (P3) | resale valuation |
| Drivers | profile, licence, docs, user link, duties, advances/settlements (P1) | behaviour score (P3+) | payroll, training |
| Customers/Suppliers | one `parties` register, contact log, balances (P1) | ageing, statements (P2) | customer portal (P6) |
| Bookings | enquiry → quote → confirm, stops, vehicle needs, rate cards, quote PDF, calendar (P1) | WhatsApp enquiry intake | self-service booking |
| Duties/Trips | assign with conflict check, accept, inspection, odometer + photo, expenses, close, change/cancel (P1) | GPS track and route compare (P3) | route optimisation |
| Money | ledger core, advances, receipts, invoices + basic GST, expenses approval, driver settlement, trip/vehicle profit (P1) | full COA, GL, TB, P&L, BS, cash flow, bank rec, GST registers, period lock (P2) | Tally export, multi-currency |
| Maintenance | service log, km/date reminders (P1) | parts, providers, downtime analysis (P2) | predictive (P5) |
| Documents | upload, versions, expiry, verification, reminders (P1) | — | document AI |
| Notifications | in-app + email (P1) | FCM push (P4), SMS/WhatsApp (P6) | — |
| GPS/Telematics | — | Traccar, live map, history, events, geofences (P3) | OBD/fuel/CAN per device, dashcam |
| Mobile app | — | driver app (P4), owner app (P4) | offline-first everything |
| AI | report query classes ready (P1) | MOVO AI, OCR, anomalies (P5) | forecasting, trip planning |
| Super admin | seed/manage orgs by CLI (P1) | full admin console (P6) | — |

---

## 3. Missing requirements, conflicts, postponements

**Missing from the brief (all important for Indian travel operators):**
1. **Duty slip / trip sheet** with customer acknowledgement (name + signature or OTP at close). This is the dispute evidence and the billing basis.
2. **Rate cards and quote engine:** per-km with a daily minimum (for example 250 km/day), per-day or package rates, driver bata, night halt, extra hours. Tolls, parking and permits at actuals. AC/non-AC.
3. **Hired/attached vehicles:** sub-contracting to other operators. You pay the supplier, bill the customer and track the margin per duty. This is core for agencies. Model `vehicles.ownership_type = owned|attached|hired` from day one.
4. **Interstate permits, border tax, tolls, FASTag** as duty expenses and billable extras.
5. **Fuel log** (litres, price, odometer, full-tank flag). Mileage baselines need it, and fuel anomaly detection depends on it.
6. **Odometer reading ledger** with photo evidence. "Unaccounted km" = odometer delta − duty km. Owners care about this (private use of vehicles).
7. **FY-based gapless numbering** per org, branch and document type (invoice, receipt, booking).
8. **Opening balances and CSV import** (vehicles, parties, outstanding invoices). Without them onboarding stalls.
9. **Period lock and financial year.**
10. **Multiple GSTINs** (a branch in another state). Place of supply decides CGST+SGST versus IGST. **RCM** for corporate customers. **TDS 194C** on payments to transporters. *Verify with your CA.*
11. **Indian number formatting** (₹1,23,456.00) via `NumberFormatter('en_IN')`. `intl` is already enabled.
12. **Never store full Aadhaar numbers** (Aadhaar Act restrictions). Store masked or last-4 only, if at all.
13. **SMS DLT registration (TRAI)** and **WhatsApp template approval**. Both take weeks, so start them before notifications go live.
14. **Privacy:** driver tracking consent records, a location-data retention period, export and deletion workflows, and a tenant DPA (MOVO is the processor for tenants' data).
15. **Idempotency keys** on every mobile/API write, for safe retries and offline sync.
16. **Support tooling:** impersonation only with tenant consent, always audited.
17. **Tenant branding on tenant documents:** the org's logo on invoices and quotes, not MOVO's.
18. **Tally export** of journals/vouchers. Most Indian CAs use Tally, so this is a strong adoption lever (P2/P6, optional).
19. **Cancellation and refund policy** configurable per org.
20. **Driver safety in the app:** data-entry screens lock while GPS speed > 10 km/h (P4).
21. **Backup RPO/RTO targets:** pilot RPO 24 h. At launch RPO ≤ 1 h via binlog or managed point-in-time recovery.

**Conflicts in the brief, and the resolutions:**
- "Basic income/expense in P1" versus "proper double-entry". Resolved: ledger core in P1 (Rec. 1).
- "Mobile app in P4" versus "driver workflow and GPS needed earlier". Resolved: mobile web for drivers in P1, Traccar Client for phones in P3, Flutter in P4.
- "Bootstrap 5" versus "distinctive, not generic". Resolved: a custom SCSS token layer and our own Blade components. No default Bootstrap look.
- "Hardware-agnostic" versus "no heavy infrastructure". Resolved: Traccar *is* the agnostic layer. It runs in the cloud, never locally.

**Postpone or keep optional:** customer portal, multi-currency, multilingual UI (keep strings in `lang/` from day one so this stays cheap), route optimisation, insurance comparison, resale valuation, dashcams, fatigue detection, full payroll (keep salary/bata payables only), WhatsApp automation, e-invoicing (only when a tenant crosses the threshold), CAN bus.

**Done more cheaply than the brief implies:**
- Traccar's built-in trips/stops/summary reports and overspeed/geofence/motion events. Do not compute these from raw points.
- Fortify (auth), Sanctum (API tokens and device list), spatie/laravel-permission (team-scoped roles), spatie/laravel-activitylog (audit).
- Database queue + scheduler instead of Redis. `wire:poll` instead of WebSockets. Native `<input type=date|file capture>` before JS widgets.
- dompdf for quotes and invoices. LLM vision for receipt OCR instead of an OCR pipeline.

---

## 4. Critical risks and mitigation

| # | Risk | Impact | Mitigation |
|---|---|---|---|
| 1 | Scope far larger than one developer | Never ships | Phase gates, thin vertical slices, Wenza usage decides priority |
| 2 | Accounting errors | Loss of trust, legal exposure | Posting invariants in one service, DB constraints, invariant tests, nightly integrity job, CA review of COA and posting maps |
| 3 | Cross-tenant data leak | Fatal for a SaaS | Fail-closed global scope, composite FKs, `#[Locked]` Livewire IDs, isolation test suite, 404 on foreign IDs |
| 4 | Phone GPS unreliable (OEM battery killers, dead zones) | Bad km/alerts | Foreground service, offline buffer, "tracking lost" alerts, odometer photo as billing truth, hardware for owned fleet |
| 5 | Hardware claims (OBD, fuel, AIS-140) | Broken promises | Buy-and-test PoC; compatibility matrix per device model; feature flags per device |
| 6 | Maps and LLM costs grow | Margin loss | GCP budget alerts, autocomplete session tokens, per-org AI quotas, caching within ToS |
| 7 | Laptop RAM (8 GB, ~0.7 GB free) | Slow dev, Gradle failures | RAM upgrade; heavy services in cloud; no emulator, no Android Studio; Gradle heap caps |
| 8 | `artisan serve` is single-worker on Windows | Slow when web + phone hit it together | Acceptable in dev; production uses nginx + PHP-FPM |
| 9 | Regulatory drift: GST rates changed in the Sept-2025 rationalisation, DPDP Rules 2025 phase in, AIS-140 is state-specific | Wrong tax or compliance claims | Tax rates are config data; "verify with CA/lawyer" checkpoints; no compliance claims in marketing |
| 10 | "MOVO" trademark conflict | Forced rebrand | IP India search (classes 9, 39, 42) + domain check before the brand kit |
| 11 | Overfitting to Wenza | Unsellable | Settings and rate cards; a second pilot tenant |
| 12 | Data loss | Fatal | Nightly encrypted off-site backups from the first pilot day; monthly restore drill; immutable ledger |
| 13 | Livewire slowness on big tables | Poor UX | Server pagination, indexes, `Model::preventLazyLoading()` in dev |

---

## 5. Stack validation against your laptop

**Verdict: the stack fits, with three adjustments.** Use MariaDB, not MySQL. Run PHP 8.3 in workspace scope. Keep Traccar off the laptop.

- **Laravel 13** (released 17 Mar 2026, PHP ≥ 8.3) + **Livewire 4** + Alpine (bundled with Livewire) + **Bootstrap 5.3 SCSS** via Vite. Node runs only at build time.
- **No new local services.** Local runtime = existing MariaDB (~340 MB observed) + `php artisan serve` (~50 MB) + optional `npm run dev` (~150 MB). Apache can stay stopped while working on MOVO.
- **RAM budget:** VS Code ~1 GB, Claude ~0.8 GB, browser ~1–2 GB, MariaDB 0.35 GB, Windows ~2.5 GB. That already fills 8 GB. A Flutter/Gradle build adds 2–3 GB. **16 GB is strongly recommended before Phase 4.** Add one 8 GB DDR4-3200 SO-DIMM in the free slot. A matching module gives dual-channel, which also speeds up the iGPU. Check that the HP 240 G9's slot is user-accessible before buying.
- **Install now:** nothing system-wide. Composer and npm packages go inside the project only.
- **Install at Phase 3/4:** Flutter SDK (zip), Temurin JDK 17 (zip), Android command-line tools (no Android Studio, no emulator). About 12 GB of disk.
- **Hosted, never local:** Traccar, production app + DB, object storage, transactional email, error tracking (Sentry free tier), Google Maps, the LLM API, FCM, SMS/WhatsApp.
- **Flutter without an emulator:** USB debugging on your phone. `adb reverse tcp:8000 tcp:8000` lets the phone reach `localhost:8000` without firewall changes. Wireless `adb pair` works on Android 11+.
- **GPS integration:** Laravel ↔ Traccar REST API (token) + Traccar event webhooks (§9).
- **AI integration:** `laravel/ai` agent with a fixed set of read-only tools (§11).

---

## 6. Recommended architecture

**Modular monolith, one Laravel app, plain folders. No modules package.**

```
movo/                       (git repo root; .htaccess "Require all denied")
  backend/                  Laravel 13 app
    app/Domain/<Module>/    Models, Actions, Policies, Events, Enums, Queries
    app/Livewire/<Module>/  web UI components
    app/Http/Controllers/Api/V1/   (P4) thin, call the same Actions
    database/migrations/    single ordered folder
    resources/views/<module>/  resources/scss/ (tokens)
  mobile/                   Flutter app (P4)
  brand/                    SVG logos, token JSON shared by web + Flutter
  docs/                     this analysis, ADRs
```

Modules: `Tenancy, Identity, Fleet, People, Parties, Bookings, Operations, Ledger, Billing, Documents, Maintenance, Notifications, Telemetry (P3), Reports, Ai (P5), Platform (P6)`.

**Rules:**
- Business logic lives in **Actions**: single-purpose classes such as `CreateBooking`, `AssignDuty`, `StartDuty`, `IssueInvoice`, `PostJournalEntry`.
- Livewire components and API controllers only validate input and call Actions.
- A module never writes another module's tables. It calls that module's Action.
- A ledger posting happens **inside the same DB transaction** as its source document.
- Events (`ShouldDispatchAfterCommit`) are used only for side effects: notifications and cache.

**API (P4):** `/api/v1`, JSON, Sanctum bearer tokens (one per device), org chosen by the `X-Organization-Id` header and validated against membership on every request. Other rules:
- API Resources for output. Cursor pagination.
- One error shape: `{message, errors}`, with 422/403/404/409.
- `Idempotency-Key` header on every POST, stored 24 h.
- OpenAPI docs generated from code (Scramble; verify Laravel 13 support).

**Deployment:**
- **Pilot (R0–P5):** one Oracle Always Free ARM VM running the app, MariaDB and Traccar (separate DB and process). Full details in the v0.2 section.
- **First outside customers:** Traccar moves to its own VM. Documents move to an S3-compatible private bucket.
- **P6:** managed DB with point-in-time recovery, 2 app nodes behind a load balancer, Redis (cache/queue/session) + Horizon, a staging environment, CDN. Hostnames: `app.` (web + `/api/v1`), `admin.` (platform admin), `gps.` (Traccar ingest).

---

## 7. Database architecture

**Conventions:**
- InnoDB, `utf8mb4_unicode_ci`.
- `BIGINT UNSIGNED AUTO_INCREMENT id`.
- **Every tenant table starts with `organization_id`** and has `UNIQUE(organization_id, id)`. Tenant FKs are **composite**: `(organization_id, x_id) → x(organization_id, id)`. The DB itself then rejects cross-tenant references.
- UTC `DATETIME` for instants. `DATE` in org-local time for business dates (invoice date, expense date).
- Money is `BIGINT` with the `_minor` suffix. Rates are `INT` basis points (`_bp`). Litres are `DECIMAL(10,3)`. Odometer is `INT` km.
- Enums are `VARCHAR(32)` + PHP backed enums. Do not use MariaDB `ENUM`.
- JSON only for settings, checklist answers and provider payloads.
- Master data is archived (`archived_at`) and never hard-deleted once referenced. Financial documents are cancelled or reversed, never deleted.

**Major entities (phase in brackets):**
- **Tenancy/Identity [P0–1]:** `organizations` (legal name, GSTIN, state_code, timezone, currency, fy_start_month, status, plan_code, settings), `branches` (GSTIN, state_code), `users` (global; email and/or phone), `organization_user` (status, branch scope), `invitations`, spatie `roles/permissions` (team = organization), `sessions`, `personal_access_tokens`, `login_events`, `activity_log`.
- **Fleet/People [P1]:** `vehicles` (reg_no normalised and unique per org, make/model/year, category, seats, fuel, ownership_type, owner_party_id, purchase data, lifecycle_status), `odometer_readings` (km, read_at, source, photo, duty_id), `drivers` (user_id nullable, licence no/class/expiry, pay_type, rates), `inspection_templates`.
- **Parties/Bookings [P1]:** `parties` (is_customer/is_supplier, type, GSTIN, state_code, contacts), `party_notes`, `rate_cards`, `bookings` (number, party, status, pax, pricing basis), `booking_stops`, `booking_vehicle_needs`, `quotations` (versioned; PDF).
- **Operations [P1]:** `duties` (booking_id nullable, vehicle_id, driver_id, status, planned/actual start/end, start/end readings, parent_duty_id, customer ack), `duty_status_events`, `duty_inspections`, `expenses` (category, amount, tax, paid_from, vehicle/duty/driver/supplier, receipt, status draft→submitted→approved→posted, client_uuid UNIQUE), `fuel_logs`.
- **Ledger/Billing [P1 core, P2 rest]:** `accounts` (type, subtype, parent, system_key), `journal_entries` (number, date, source_type/id, purpose, status, reversal_of_id, posted_by; UNIQUE(org, source_type, source_id, purpose)), `journal_lines` (account, debit_minor, credit_minor, plus dimension columns: branch, vehicle, duty, booking, party, driver), `number_sequences`, `tax_codes`, `invoices`/`invoice_lines` (SAC, place of supply, CGST/SGST/IGST, duty/vehicle per line), `payments`/`payment_allocations`. [P2] `period_locks`, `credit_notes`, `supplier_bills`, `bank_statement_lines`, `loans`/`loan_installments`, `depreciation_runs`.
- **Maintenance [P1 lite]:** `service_schedules` (every_km / every_days), `maintenance_jobs` (opened/closed = downtime).
- **Documents [P1]:** `documents` (polymorphic owner, type, number, issued_on, expires_on, verification, meta), `document_versions` (path, mime, size, sha256, uploader), `reminder_deliveries` (UNIQUE dedupe key).
- **Notifications [P1]:** Laravel `notifications` table, `notification_preferences`.
- **Telemetry [P3]:** `devices` (traccar_device_id, unique_id/IMEI, kind phone/gps/obd/ais140, capabilities), `device_assignments`, `tracking_events` (low-volume alerts), `geofences`; GPS summary fields on `duties`. **Raw positions stay in Traccar's own database.**
- **AI [P5]:** `ai_conversations`, `ai_messages` (tool calls + results stored for traceability), `ai_usage`.
- **Platform [P6]:** `plans` (config file first), `subscriptions`, `platform_admins`, `platform_invoices`.

```
organization ─< branch            organization ─< membership >─ user (role per org)
party(customer) ─< booking ─< booking_stop
booking ─< duty >─ vehicle ,  duty >─ driver ,  duty ─< odometer_reading / inspection / expense
booking ─< invoice ─< invoice_line (→ duty, vehicle)
invoice | payment | expense | settlement | loan_installment ─1 journal_entry ─< journal_line (→ account + dimensions)
vehicle | driver | party | org ─< document ─< document_version
vehicle ─< device_assignment >─ device ═ Traccar device
```

---

## 8. Multi-tenant security strategy

1. **Context resolution:**
   - Web: session `current_organization_id`, checked against an active membership on every request.
   - API: the `X-Organization-Id` header, with the same check.
   - The org is stored with Laravel `Context`, so it propagates into queued jobs automatically.
   - Scheduler jobs loop over orgs and set the context explicitly.
2. **`BelongsToOrganization` trait:**
   - A global scope filters by the current org, and the org id is filled in on create.
   - It **fails closed**: querying a tenant model without an org context throws an exception.
   - Cross-tenant access exists only in the Platform module through an explicit `allTenants()` that is audited.
3. **Composite FKs** (§7), plus `Rule::exists(...)->where('organization_id', …)` in validation.
4. **Policies on every action:** permission + branch scope + ownership. A driver sees only their own duties. An accountant has no GPS or user admin by default.
5. **Livewire:** public properties can be changed by the client. Mark record IDs `#[Locked]` and re-authorise inside every action.
6. **Foreign IDs return 404, not 403.**
7. **Files:**
   - Private disk, paths `orgs/{id}/…`.
   - Served only through an authorised controller or 5-minute signed URLs.
   - MIME sniffing, size limits, SHA-256 hash.
8. **Caches, logs and search keys** always include the org id.
9. **Auth hardening:**
   - Fortify rate limits (5/min per identifier + IP).
   - `Password::min(10)->uncompromised()` (sends a 5-character hash prefix to HIBP).
   - TOTP 2FA optional for tenants and mandatory for platform admins.
   - Deactivating a member revokes their sessions and tokens at once.
10. **Platform admin** has a separate guard, table and subdomain. Support access requires tenant consent and is audited.
11. **Tests:** a data-provider isolation suite runs every tenant model and route against two orgs (read, update, delete, FK injection) and fails CI on any leak.
12. **Regulatory (verify, do not claim):** DPDP Act 2023 + DPDP Rules 2025 (phased start) → consent notices, retention, breach process, processor DPA. GST books retention is about 6+ years, so erasure means anonymising PII while keeping the ledger.

---

## 9. GPS and telematics strategy

**Traccar verdict: integrate, do not rebuild.** Reasons:
- Apache-2.0 licence, so commercial use is fine.
- 200+ device protocols.
- Built-in trips, stops, summaries, geofences, overspeed, motion and online/offline events.
- Rebuilding protocol parsers would take months.

**Costs:** a Java service needing about 1–2 GB RAM, so cloud VPS only. Its database is owned by Traccar.

```
GPS / OBD / AIS-140 devices ──TCP/UDP──▶ Traccar (VPS #2, own DB)
Traccar Client (P3) / MOVO app (P4) ──HTTPS OsmAnd──▶ Traccar
Traccar ──event.forward.url (JSON + secret header)──▶ Laravel /webhooks/traccar
Laravel ──REST + token──▶ Traccar: devices, groups, latest positions, route, trips/stops/summary, geofences
Browser live map ──poll 10 s──▶ Laravel /live (tenant-filtered, cached 5 s)
```

- **Mapping:**
  - One Traccar *group* per org.
  - Only Laravel creates devices, through the API. Tenants never see the Traccar UI.
  - `devices.traccar_device_id` ↔ `device_assignments` ↔ `vehicles`.
- **Webhook volume:** forward events only, not every position. Volume stays low and PHP is never on the hot path.
- **Data classification:** every value shown carries a source badge:

| Value | Source | Class |
|---|---|---|
| Position, speed | GNSS | Measured (GPS) |
| Distance | Traccar totalDistance | GPS-derived |
| Odometer (billing) | Driver reading + photo | Measured (manual) — **billing truth** |
| Device odometer, RPM, DTC | OBD/CAN, if supported | Measured (vehicle) |
| Ignition | Wired input / OBD; phones have none | Measured or unavailable |
| Idle time | Ignition on + speed 0 (phone: speed 0 during duty) | Derived / Estimated |
| Fuel level | Calibrated sensor / OBD | Measured, else "not available" |
| Mileage km/l | Fuel logs ÷ km | Calculated |

- **Quality handling:**
  - Use Traccar's `fixTime` / `deviceTime` / `serverTime`.
  - **Stale** = no fix for longer than X minutes (configurable). Show a badge, not a dot.
  - **Tracking lost** = a duty is in progress and no data has arrived for 15 minutes. Alert the manager and the driver.
  - GPS km and odometer km differ by more than 10% → flag the duty for review.
  - *PoC check:* how Traccar treats late or buffered points (duplicates, out-of-order, the latest-position update).
- **Alerts:**
  - Overspeed (speed limit set per group or device).
  - Geofence enter/exit.
  - **Unauthorised movement** = `deviceMoving` while the vehicle has no active duty. This is a high-value alert for owners.
  - Device offline, low battery (where reported).
  - Route deviation via a corridor geofence built from the planned route polyline (Traccar polyline geofence; *verify in PoC*).
- **Phone tracking (P4):**
  - Android foreground service of type `location`, started by "Start duty", with a persistent notification ("Sharing location for Duty #123").
  - It needs only *while-in-use* permission, not `ACCESS_BACKGROUND_LOCATION`, which avoids the Play background-location review. The Play foreground-service declaration (with a demo video) is still needed.
  - It stops at "End duty". There is no tracking off-duty.
  - Points are buffered locally (SQLite) with original timestamps.
  - Sampling: distance filter ~30–50 m, 10–15 s interval while moving.
  - An in-app guide covers OEM battery settings.
- **Hardware PoC:**
  - Buy 1 budget GT06-family tracker with wired ignition, plus 1 Teltonika FMC-series unit (OBD or wired).
  - Check Traccar protocol support and India pricing first. Add an M2M SIM.
  - Fuel sensors need tank calibration, so treat them as a separate PoC.
  - **AIS-140:** treat it as a device *compliance attribute* (certified model, state backend registration). MOVO only consumes such devices via secondary-server forwarding if the device supports it. MOVO never claims compliance.
- **Scale:** one vehicle at 10 s for 8 h/day ≈ 1 M points/year. Set Traccar retention at 6–12 months. Duty GPS summaries are copied into MOVO and kept forever, so reports never depend on raw points.
- **Maps:** Google Maps JS + Places Autocomplete (session tokens) + Routes API (planned km for quotes), with a GCP budget alert. Evaluate Leaflet + a commercial OSM tile provider for the live map if map-load costs grow. Verify current free caps per SKU.

---

## 10. Accounting architecture and integrity

**Posting service (`Ledger\PostJournalEntry`) invariants, all enforced in one place:**
1. At least 2 lines. Each line has exactly one positive side (DB `CHECK`). Σdebit = Σcredit > 0.
2. Accounts belong to the same org, are active and are leaf (postable).
3. The date is not inside a locked period.
4. **Idempotent:** `UNIQUE(org, source_type, source_id, purpose)`. A re-post returns the existing entry, and a concurrent duplicate fails at the DB.
5. Atomic with the source document. Gapless number from `number_sequences` (`SELECT … FOR UPDATE`).
6. **Immutable:** posted entries and lines have no update or delete path (model guards throw). A correction is a reversal entry (`reversal_of_id`) + a new entry.

**Default posting map** (system accounts via `system_key`; the CA reviews before P2 closes):

| Event | Debit | Credit |
|---|---|---|
| Customer advance | Bank/Cash | Customer Advances (liability) [party, booking] |
| Invoice issued | Receivable [party] | Trip Revenue [vehicle, duty, booking] + Output CGST/SGST or IGST |
| Advance applied | Customer Advances | Receivable |
| Balance received | Bank/Cash | Receivable |
| Driver advance | Driver Advances [driver] | Cash |
| Fuel paid from advance | Fuel Expense [vehicle, duty] + Input GST | Driver Advances [driver] |
| Hired vehicle | Vehicle Hire Expense [duty] | Payable [supplier] |
| EMI paid (P2) | Loan (principal) + Interest Exp [vehicle] | Bank |
| Depreciation (P2) | Depreciation Exp [vehicle] | Accumulated Depreciation [vehicle] |
| Invoice cancelled | Mirror reversal + credit note | |

- **Dimensions are real columns** on `journal_lines`, not EAV. Vehicle P&L, duty P&L and branch P&L are therefore one `GROUP BY`.
- **Every report reads `journal_lines` only.** Reports reconcile by construction. Retained earnings are computed in the balance sheet, so no closing entries are needed.
- **Nightly integrity job:** zero unbalanced entries, TB debit = credit, AR/AP subledger = control account. Any failure alerts the owner and the platform.
- **Accrual by default**, with a "cash received" view for owners who think in cash.
- **GST:**
  - `tax_codes` are org data. Inclusive/exclusive pricing per line. SAC per line (9964/9966 typical).
  - Place of supply comes from party vs. branch state.
  - Sales and purchase registers + GSTR-1/3B *summary exports for your CA*. MOVO does no filing.
  - Rates and RCM rules changed in the Sept-2025 rationalisation, so **verify the current rates with your CA**.
  - E-invoicing only when a tenant needs it.

---

## 11. AI architecture

- **`laravel/ai` agent "MOVO AI"** with a **fixed catalogue of read-only tools**. Each tool wraps a Reports query class that the UI also uses:
  - `profit_and_loss(period, branch?)`
  - `vehicle_profitability(period, vehicle?)`
  - `duty_profitability(period, filter)`
  - `receivables(as_of)`
  - `expiring_documents(days)`
  - `upcoming_emis(period)`
  - `utilisation(period)`
  - `driver_distance(period)`
  - `top_destinations(period)`
  - `expense_anomalies(period)`
  - `fuel_efficiency(period, vehicle?)`
- Tools run **as the asking user**, in their org and with their permissions. A tool they cannot use is never offered to the model.
- **Traceability:** every tool returns `{data, period, method, filters, completeness_notes, report_url}`. The UI renders numbers from the tool output in a table and links to the same report. The LLM writes only the explanation.
- **Number guard:** every number in the LLM's text must appear in the tool outputs, otherwise the answer is flagged "unverified".
- **No SQL from the model, ever.**
- **Writes:** the model can only *propose* drafts (a quotation, an expense from a receipt). A human confirms them in the normal form.
- **Practical capabilities, in order of value:**
  1. Q&A over reports.
  2. Receipt OCR → draft expense (vision model; the user confirms).
  3. Anomaly rules: km/l versus the vehicle's baseline, expense/km z-scores, unaccounted km.
  4. Maintenance due-prediction from km/date rules.
  5. Quote drafting.
  6. Seasonal forecasting, only after ≥ 12 months of data.
- **Governance:**
  - Send aggregates, not raw PII.
  - Per-org monthly token quota (plan entitlement). Usage logged per request.
  - A 50-question eval set from Wenza data, run before choosing or changing provider and model.
  - Cross-border transfer under DPDP: verify.

---

## 12. Brand and design system direction

**Name and tagline:** run the trademark and domain check first (Rec. 11).

- **Brand tagline:** keep *"Move Smarter. Manage Better."* It is clear and parallel, but generic.
- **India-market positioning line:** *"Every vehicle. Every trip. Every rupee."* It is concrete and says "unified + accounting".

**Logo concept: "Route M".**
- A monoline M drawn as **one continuous route path** with rounded joins.
- A **filled start node** (teal) at the lower-left terminal and a **ring end node** at the lower-right.
- It reads as M, a route, waypoints and connectivity. No pin, wheel or car.
- Built on a 24-unit grid. The icon stroke is 3 units. The favicon/16 px variant has a 4-unit stroke and drops the ring.
- Alternatives rejected: "chevron M" (generic, motion-cliché) and "node-grid M" (too technical at small sizes).

**Brand kit deliverables (Milestone 1, task T2):** primary, horizontal, icon-only, monochrome, light and dark versions as SVG. Android adaptive icon (foreground/background/monochrome layers). Favicon SVG + 32 px + `.ico`. Compact sidebar mark.

**Style:** Swiss/minimal, data-dense. The ui-ux-pro-max output confirmed this style. I **rejected** its Calistoga display serif, its orange CTA and its "avoid dark mode" (the brief requires a dark theme).

**Colour tokens (contrast checked with WCAG formulas):**

| Token | Light | Dark | Notes |
|---|---|---|---|
| brand-midnight | `#0B1230` | — | Logo, app icon background (18.4:1 vs white) |
| primary (fill/link/ring) | `#3346D3` | `#8D98FF` (text/ring) | White on primary 7.1:1; dark ring 6.8:1 |
| primary-hover / pressed | `#2A3AB5` / `#22308F` | button fill `#4F5FEA` | White on `#4F5FEA` 5.05:1 |
| primary-subtle bg / text | `#EEF0FD` / `#2A3AB5` | primary @ 14% | 7.8:1 |
| accent teal (graphic) | `#0D9488` | `#2DD4BF` | Logo nodes, route lines; 3.7:1 graphic |
| accent teal (text) | `#0B7A75` | `#2DD4BF` | 5.2:1 / 10.3:1 |
| bg / surface / surface-2 | `#F7F8FA` / `#FFFFFF` / `#F1F3F6` | `#0B0F17` / `#121826` / `#192132` | |
| border (divider) / input border | `#E1E5EB` / `#858FA1` | `#263044` / `#66728C` | Input border ≥ 3:1 (1.4.11) |
| text / secondary / tertiary | `#161B26` / `#4A5365` / `#646D80` | `#E7EAF0` / `#A4ADBD` / `#8691A4` | All ≥ 4.8:1 on their backgrounds |
| success fg / bg | `#0E7553` / `#E7F5EE` | `#3CC98D` / 12% tint | Badge 5.1:1 |
| warning fg / bg | `#985606` / `#FDF2E2` | `#F0A53A` / 12% tint | 5.2:1 |
| danger fg / bg | `#C2302B` / `#FCEAE9` | `#F47C76` / 12% tint | 4.8:1 |
| info fg / bg | `#1C68A8` / `#E6F0FA` | `#5DAAF0` / 12% tint | 5.1:1 |

Chart categorical colours: `#3346D3`, `#0D9488`, `#D97706`, `#7C3AED`, `#DB2777`, `#64748B`. Series always also differ by line style or direct label.

**Typography:**
- **Inter** (variable, self-hosted woff2 on web, bundled TTF in Flutter). Weights 400/500/600 only.
- **Tabular numerals** (`font-variant-numeric: tabular-nums`) on all money, km and date columns. Money is right-aligned.

| Role | Size/Line | Weight | Flutter M3 |
|---|---|---|---|
| caption / badge / label | 12/16 | 500 | labelMedium |
| small (secondary table text) | 13/18 | 400 | bodySmall |
| body (default UI) | 14/20 | 400 | bodyMedium |
| body-lg (mobile forms, reading) | 16/24 | 400 | bodyLarge |
| card title | 16/24 | 600 | titleMedium |
| section title | 18/26 | 600 | titleLarge* |
| page title | 20/28 | 600 | titleLarge |
| KPI number | 28/36 | 600 tnum | headlineMedium |

**Spacing** (4-pt): 4, 8, 12, 16, 20, 24, 32, 40, 48, 64. These override Bootstrap `$spacers`.

**Radius:**
- Web: 4 (badges, checkboxes), 6 (buttons, inputs), 8 (cards, menus), 12 (dialogs, drawers), pill.
- Flutter: M3 shapes 8/12/16, bottom sheets 28.

**Elevation:**
- Default: flat + 1 px border.
- Menus: `0 4px 12px rgba(16,24,40,.08)`.
- Dialogs: `0 16px 40px rgba(16,24,40,.16)`.
- Dark mode uses surface tone instead of shadows.

**Layout:**
- Bootstrap breakpoints (576/768/992/1200/1400).
- Sidebar 248 px, collapsing to 64 px. Off-canvas below 992 px. Header 56 px.
- Content padding 24 px (16 px on mobile). Forms max 720 px wide.
- Controls are 36 px high, or 44 px under `pointer: coarse`.

**Motion:** 150 ms hover/press, 200 ms menus, 250 ms drawers, ease-out. `prefers-reduced-motion` respected. No GSAP.

**Icons:** Lucide (ISC licence), 16/20 px, one stroke weight, on both web (Blade icon package or SVG sprite) and Flutter. Icon-only buttons always get `aria-label`.

**Components (Blade, then Flutter equivalents):**
- Buttons: primary, secondary, ghost, danger; sm 32, md 36, lg 44.
- Form fields: input, select, textarea, money (₹ prefix, `en_IN` grouping), date (native), file/camera.
- Checkbox/radio/switch.
- Table (search, filters, sort, pagination, column visibility, CSV export, row actions, sticky header).
- Status badge: **icon + label + colour, never colour alone**.
- Others: card, tabs, dialog (typed confirmation for irreversible actions), drawer (quick view/edit), toast, dropdown, breadcrumb, empty state (one sentence + one action), skeleton loading, inline field errors + top error summary on long forms, error page with request ID.

**Status vocabulary (one word per concept, used everywhere):**
- Vehicle: Available · Booked · On trip · In maintenance · Inactive · Sold
- Duty: Scheduled · Assigned · Accepted · In progress · Completed · Closed · Cancelled
- Booking: Enquiry · Quoted · Confirmed · In progress · Completed · Cancelled
- Invoice: Draft · Issued · Part-paid · Paid · Overdue · Cancelled
- Document: Valid · Expiring · Expired · Missing · Unverified
- Tracking: Moving · Idle · Parked · Stale · Offline · No device

**Accessibility:** WCAG 2.2 AA target. Visible focus ring (2 px primary + 2 px offset). Labels on every field. Keyboard paths through tables and dialogs. Focus is not obscured by the sticky header. Lighthouse/axe a11y ≥ 95 on key pages. 360 px with no horizontal scroll.

---

## 13. Web and Android application structure

**Web sidebar:**
- **Dashboard**
- **Operations:** Bookings, Duties, Calendar, Live map (P3)
- **Fleet:** Vehicles, Drivers, Maintenance, Documents, Devices (P3)
- **Parties:** Customers, Suppliers
- **Money:** Invoices, Receipts & payments, Expenses, Driver settlements, Accounting (P2: chart of accounts, journals, banking, loans, GST)
- **Reports**
- **MOVO AI** (P5)
- **Settings:** Organisation, Branches, Users & roles, Rate cards, Taxes, Numbering, Inspection checklists, Notifications, Subscription

**Header:** org switcher, global search (Ctrl+K: reg no., booking no., customer name/phone, invoice no., plus actions), "+ New" (booking, expense), notifications, profile.

**One record-page template:** a header with key facts, status and primary actions, then tabs (Overview · Duties · Money · Documents · Activity).

**Owner dashboard (every number links to a filtered list):**
- **Today:** vehicles by operational status; today's pickups (time, customer, vehicle, driver, status); unassigned bookings in the next 48 h.
- **Attention:** expired or expiring documents (≤ 30 d); service due; stale tracking (P3); expenses awaiting approval.
- **Money:** cash and bank balances; receivables due and overdue; this month's revenue/expense/profit vs. last month (one line chart); vehicles ranked by profit per km.

**Android (one Flutter app, role-based shell after login + org pick, Material 3):**
- **Owner/Manager tabs:** Home · Bookings · Fleet (list + live map) · Money · More (Drivers, Documents, Reports, Settings). "Ask MOVO" sits in the Home app bar.
- **Driver:**
  - **Today** is one large card for the current or next duty with one primary action ("Start duty" / "Add expense" / "End duty").
  - Tabs: Duties · Expenses · Profile.
  - An always-visible tracking chip (Sharing / Off — tap to fix) and an offline-queue counter.
  - Forms lock above 10 km/h.
  - 48 dp minimum targets, 56 dp primary buttons.
- **Offline:** driver facts (odometer, expense, inspection) are append-only with a client UUID. The server wins on assignments.

---

## 14. Phased roadmap

| Phase | Scope highlights | Size | Depends on | Key acceptance |
|---|---|---|---|---|
| **P0 Foundation** (2–3 wk) | repo, Laravel 13, CI, tokens + app shell, auth, tenancy, RBAC, brand kit v1 | M | trademark check | isolation + permission suites green; styleguide AA |
| **P1 Core ops** (10–14 wk) | M1 Fleet & compliance → M2 Parties, bookings, quotes, calendar → M3 Duties + driver mobile web → M4 Ledger core, invoices, receipts, expenses, settlements, duty/vehicle profit → M5 Dashboard, reports, maintenance lite, CSV import | L | P0 | Wenza runs all bookings and duties in MOVO for 4 weeks; profit per duty = hand-checked numbers |
| **P2 Accounting** (8–10 wk) | COA admin, manual journals, GL/TB/P&L/BS/cash flow, AR/AP ageing, supplier bills, credit notes, bank rec (CSV), loans/EMI, depreciation, GST registers, period lock, opening balances | XL | P1-M4 | CA signs off TB/P&L/BS for one closed month; integrity job clean |
| **P3 GPS** (5–7 wk + hardware lead time) | Traccar VPS, device registry, live map, playback, duty GPS summary, alerts, stale detection, Traccar Client for phones, OBD/fuel PoC report | L | P1-M3, hardware | 2 devices + 2 phones tracked 2 weeks; alerts fire correctly; GPS vs odometer report |
| **P4 Mobile** (8–12 wk) | API v1, driver app (duty flow, tracking service, offline queue, receipt camera, FCM), then owner views; Play internal → production | L | P3, RAM upgrade | Drivers complete 50+ duties via app; offline/reconnect tests pass on 2 OEM phones |
| **P5 AI** (5–7 wk) | `laravel/ai` agent, tool catalogue, number guard, OCR → draft expense, anomaly rules, quotas, eval set | M | P2 reports | ≥ 95% of eval questions match report numbers exactly; 0 unverified numbers shown as verified |
| **P6 SaaS launch** (8–10 wk) | self-serve signup + onboarding, plans/limits, Razorpay subscriptions, super admin, OTP (DLT), Google sign-in, legal docs, staging, monitoring, restore drill, load test, customer portal v1 | L | all | second tenant onboarded unaided; restore drill < 1 h; limits enforced |

At ~20–25 h/week the total is about **12–16 months**. GPS hardware and Play Store review can run in parallel with P2.

**Test themes per phase (brief §21):**

| Phase | Tests |
|---|---|
| P0 | Tenant isolation, permissions, audit |
| P1 | Duty/assignment conflicts, duplicate/concurrent postings, balanced journals, profit maths, reminder idempotency |
| P2 | Report-to-ledger reconciliation, reversals, period locks |
| P3 | Stale/missing/duplicate/late telemetry, device association |
| P4 | Android background behaviour, permission denial, offline/reconnect |
| P5 | AI vs. verified reports |
| P6 | Subscription limits, backup/restore, volume/performance |

---

## 15. Development environment setup (Windows) — executed only after approval

1. **Optional purchase:** one 8 GB DDR4-3200 SO-DIMM (match `M471A1K43EB1-CWE`).
2. **Repo:** `git init` in `c:\wamp64\www\projects\movo`. Add a root `.htaccess` with `Require all denied` so Apache never serves the project. Create a private GitHub repo.
3. **Database** (MariaDB 3307, via phpMyAdmin): create databases `movo` and `movo_testing` (`utf8mb4_unicode_ci`). Create user `movo@localhost` with grants on those two databases only. Yii databases are untouched.
4. **PHP 8.3 in workspace scope only.** `.vscode/settings.json` → `terminal.integrated.env.windows`:
   - `PATH=C:\wamp64\bin\php\php8.3.14;${env:PATH}`
   - `PHP_INI_SCAN_DIR=${workspaceFolder}\.dev\php`
   - `COMPOSER_MEMORY_LIMIT=-1`

   `.dev/php/movo.ini` sets `upload_max_filesize=20M`, `post_max_size=25M`, `memory_limit=512M`. Check with `php -v` and `php --ini` in that terminal. Global PATH, Apache and WAMP's php.ini stay unchanged.
5. **Laravel:**
   - `composer create-project laravel/laravel backend` (Laravel 13) with `DB_CONNECTION=mariadb`, `DB_PORT=3307`, `QUEUE_CONNECTION=database`, `MAIL_MAILER=log`, `FILESYSTEM_DISK=local` (private).
   - Run with `php artisan serve`. Use `npm run dev` only while styling. Use `php artisan queue:work` / `schedule:work` only when testing jobs.
6. **Packages:** `livewire/livewire`, `laravel/fortify`, `laravel/sanctum` (P4), `spatie/laravel-permission`, `spatie/laravel-activitylog`, `barryvdh/laravel-dompdf` (M2), a Lucide Blade icon package. Dev: `pestphp/pest`, `larastan/larastan`, `laravel/pint`. **Verify Laravel 13 compatibility at install.** No other dependencies without a reason.
7. **CI:** GitHub Actions runs Pint, Larastan and Pest against a MariaDB 11.4 service. Tests run in the cloud, not on the laptop.
8. **Phase 3/4 only:**
   - Flutter SDK zip → `C:\dev\flutter`. Temurin JDK 17 zip → `C:\dev\jdk17`. Android cmdline-tools → `C:\dev\android-sdk` (`platform-tools`, one platform, one build-tools).
   - Env vars at user level or workspace scope only.
   - `~/.gradle/gradle.properties`: `org.gradle.jvmargs=-Xmx1536m`. Run `gradlew --stop` after builds.
   - Phone over USB + `adb reverse`.

---

## 16. Complexity and dependencies (summary)

| Phase | Size | Hardest part | External dependencies |
|---|---|---|---|
| P0 | M | Tenancy fail-closed + test harness | Trademark search |
| P1 | L | Duty lifecycle + ledger posting maps | CA input on COA and GST basics |
| P2 | XL | Correctness of every report | CA sign-off, bank CSV formats |
| P3 | L | Real-world GPS data quality | Traccar VPS, 2 devices, SIMs |
| P4 | L | Android background reliability across OEMs | Play Console account, FCM project, RAM |
| P5 | M | Tool design + eval set | LLM API key, provider eval |
| P6 | L | Billing + ops maturity | Razorpay, DLT, legal drafting |

---

## 17. Milestone 1 — "Foundation + Fleet Register & Compliance" (prioritised)

**Goal:** Wenza's real vehicles, drivers and documents are in MOVO, on a pilot server. Expiry reminders arrive by email and in-app. The tenant, permission and design foundations are proven by tests.

**T1 Repo & tooling**
- **Objective:** a reproducible, isolated project.
- **Scope:** §15 steps 2–7, monorepo folders, `docs/analysis.md` (this document) + `docs/adr/` (decisions listed above).
- **Dependencies:** approval.
- **Files:** `.htaccess`, `.vscode/settings.json`, `.dev/php/movo.ini`, `backend/*`, `.github/workflows/ci.yml`.
- **Expected behaviour:** `php -v` = 8.3 in the workspace terminal only.
- **Acceptance:** `php artisan test` green locally and in CI; `http://localhost/projects/movo/.env` returns 403; the Yii sites still load.
- **Tests:** CI pipeline itself.

**T2 Brand kit v1 + tokens + app shell**
- **Objective:** one visual system from day one.
- **Scope:**
  - Route-M SVG set (§12).
  - `resources/scss/_tokens.scss` (light/dark via `[data-bs-theme]`) and the Bootstrap overrides.
  - Self-hosted Inter, Lucide icons.
  - Guest + app layouts (sidebar, header, org switcher slot, theme toggle system/light/dark).
  - Blade components (§12 list).
  - A `/styleguide` page (local/staging only) that renders every component in both themes.
- **Dependencies:** T1, trademark check.
- **Files:** `brand/*.svg`, `brand/tokens.json`, `backend/resources/scss/*`, `backend/resources/views/components/*`, `backend/resources/views/layouts/*`.
- **Acceptance:** axe/Lighthouse a11y ≥ 95 on the styleguide; every token pair meets the §12 ratios; no horizontal scroll at 360 px; keyboard reaches every control with a visible focus.
- **Tests:** visual QA screenshots (light/dark, 360/1280) attached to the task.

**T3 Auth (Fortify)**
- **Scope:**
  - Registration creates user + organisation + Owner membership (state, timezone default Asia/Kolkata).
  - Login by email *or* phone + password.
  - Reset, email verification, optional TOTP 2FA.
  - `login_events`; throttling.
- **Dependencies:** T1–T2.
- **Files:** `app/Domain/Identity/*`, `app/Providers/FortifyServiceProvider.php`, `resources/views/auth/*`.
- **Acceptance:** all flows work; the 6th failed login within a minute returns 429; login history is visible.
- **Tests:** Pest feature tests per flow.

**T4 Tenancy core**
- **Scope:** `organizations`, `branches`, `organization_user`, current-org middleware + `Context`, `BelongsToOrganization` (scope, auto-fill, fail-closed), a composite-FK migration helper, org switcher.
- **Dependencies:** T3.
- **Files:** `app/Domain/Tenancy/*`, `app/Http/Middleware/SetCurrentOrganization.php`, migrations.
- **Acceptance:**
  - A user in 2 orgs switches between them and sees only that org's data.
  - A query without context throws.
  - A cross-org FK insert is rejected by the DB.
- **Tests:** `TenantIsolationTest` harness (dataset of models and routes), reused by every later module.

**T5 Roles, permissions, invitations**
- **Scope:**
  - spatie/permission with teams = org. A code-defined permission catalogue (`config/permissions.php`).
  - Role templates (Owner, Partner, Fleet Manager, Accountant, Booking Manager, Driver, Mechanic) copied per org and editable.
  - Users & Roles settings pages.
  - Email invite (hashed token, 7-day expiry).
  - Deactivation revokes sessions and tokens.
- **Dependencies:** T4.
- **Files:** `app/Domain/Identity/Actions/*`, `app/Policies/*`, `app/Livewire/Settings/*`.
- **Acceptance:** Accountant cannot open user admin; Driver cannot reach the web back-office; a deactivated user is logged out on their next request.
- **Tests:** a permission-matrix test (role × route → allowed/denied).

**T6 Audit**
- **Scope:** activitylog on all tenant models (org id, causer, old/new values); an Activity tab component; a login-history page.
- **Acceptance:** an edit to a vehicle shows who changed what, and when.
- **Tests:** a feature test per audited action.

**T7 Data table component**
- **Scope:** a Livewire `DataTable` base with search, filters, a whitelisted sort, pagination, column visibility (remembered per browser), streamed CSV export (permission `export`), and empty/loading/error states.
- **Dependencies:** T2.
- **Acceptance:** works on a 10k-row seeded table at < 300 ms server time per page.
- **Tests:** a unit test for sort whitelist and filter binding (injection-safe).

**T8 Vehicles**
- **Scope:**
  - CRUD + archive.
  - Registration number normalised (`KL 07 AB 1234` → `KL07AB1234`) and unique per org.
  - Category, seats, fuel, ownership type, purchase data, up to 5 photos.
  - Record page (Overview · Documents · Activity).
  - Lifecycle status stored; operational status derived (only Available / In maintenance / Inactive / Sold until M3).
- **Dependencies:** T4–T7.
- **Acceptance:** duplicate registration numbers are rejected regardless of spacing or case; archived vehicles are hidden but still reachable from history.
- **Tests:** feature tests + an isolation-dataset entry.

**T9 Drivers**
- **Scope:** profile, licence number/class/expiry, emergency contact, pay type, optional link to a user (invite with Driver role). Aadhaar stored masked only, if at all.
- **Acceptance / Tests:** as T8.

**T10 Documents**
- **Scope:**
  - `documents` + `document_versions`.
  - A type catalogue per owner type. Vehicle: RC, Insurance, Fitness, PUC, Permit (state/national/AITP), Road tax. Driver: Licence, Badge, ID (masked). Org: GST certificate etc.
  - Upload rules: PDF/JPG/PNG/WebP ≤ 10 MB, MIME sniffing, SHA-256.
  - Private storage, authorised download, version history, verification status.
  - A "Compliance" list with Expired / Expiring / Missing filters.
- **Acceptance:** a file URL never works without login and permission; replacing a document keeps the old version downloadable by authorised users.
- **Tests:** access tests across orgs and roles.

**T11 Reminders & notifications**
- **Scope:**
  - Daily job at 08:00 org-local.
  - Offsets 30/15/7/1/0 days and overdue (org-configurable).
  - Database + mail notifications to holders of `documents.reminders`.
  - Dedupe via `reminder_deliveries`.
  - Bell dropdown + notification preferences.
  - Missing-mandatory-document check.
- **Acceptance:** running the job twice on the same day sends nothing new; changing an expiry date re-arms reminders.
- **Tests:** time-travel tests (`$this->travelTo`).

**T12 Dashboard v0**
- **Scope:** fleet by status, a compliance attention list, recent activity.
- **Acceptance:** each number links to the matching filtered list.

**T13 Pilot deployment** (the server already exists from R0)
- **Scope:**
  - The Oracle Always Free VM, set up by `deploy/provision.sh`.
  - The GitHub Actions auto-deploy (v0.2 section).
  - Brevo email, Sentry.
  - Nightly encrypted backup to Cloudflare R2.
  - Documents on the VM's private disk, backed up with the database. S3-compatible storage is deferred until there are other customers.
  - Wenza org created and the Winger, driver and documents entered.
- **Acceptance:** a restore of last night's backup into a scratch database succeeds and the row counts match; a real reminder email reaches you; a push to `main` is live within 5 minutes.

**Skipped in M1 on purpose:** bookings, duties, money, GPS, API, CSV import, phone OTP, Google sign-in, subscriptions. Platform admin is done via artisan commands only.

---

## Verification (how M1 is proven)

1. CI green: Pint, Larastan (level 6+), Pest, including the isolation suite, permission matrix, reminder idempotency and document access tests.
2. Manual script:
   - Register org A and org B. Invite a Fleet Manager and an Accountant into A. Add the Fleet Manager to B too and switch orgs.
   - Paste an org-A vehicle URL while in org B → 404.
   - Upload an insurance document expiring in 7 days. Run `php artisan movo:send-reminders --date=…` twice → one email in `storage/logs`, one bell item.
   - Deactivate the Accountant → their open session ends.
3. UI QA: styleguide and key pages in light and dark at 360 / 768 / 1280 px. Lighthouse a11y ≥ 95. Keyboard-only pass.
4. Pilot: Wenza data live; backup restore drill done; one real reminder received.

## Open decisions (defaults used unless you say otherwise)

1. Project stays in `c:\wamp64\www\projects\movo` with the `.htaccess` block (alternative: move to `C:\dev\movo`).
2. Hosting is Oracle Cloud Always Free (Mumbai/Hyderabad home region), with a ₹400–600/month VPS as fallback. No Forge or Ploi: a provisioning script in the repo replaces them. **You** sign up for the Oracle account and buy the domain; card verification is needed for the account.
3. The logo concept is "Route M". The trademark search happens before the T2 brand kit is final; T2 may start with tokens and the shell.
4. LLM provider decided at P5 by the eval, not now.
5. RAM upgrade before P4 (recommended now).

## 18. Phone app review (22 Dec 2026)

What was wrong on phones, and what changed:

| Problem | Change |
|---|---|
| A finished trip did not show when it started and ended, its km, its bills or what is owed. | **Trips** page (Bookings → Trips, sidebar → Trips): completed, running and coming-up trips as cards with km, bills, bills to approve and "Give driver ₹…" / "Driver to hand over ₹…". Each trip opens on a **trip sheet** (started, ended, time taken, odometer, GPS km, who signed) and a **trip account**. |
| No per-trip money view. | Trip account, from the books: customer side (quote, invoiced, received, extras not yet billed, still owed) and driver side (trip pay, bills he paid, customer cash he collected, advances or settlements, what is left). "Settle this trip" pays or receives against that trip. Pay, bills, receipts and settlements stay editable at their source, and the figures follow. |
| The office could not correct a bill. | "Change this expense" on the bill: amount, category, date, who paid, charge customer. An approved bill is re-booked (old entry reversed, new one posted). A bill already on an invoice needs that invoice cancelled first. |
| The driver could not send a forgotten bill after the trip. | For 14 days after a trip ends (as Motive allows), the driver adds a bill with the day it was paid ("Forgot a bill? Add it", also on My expenses). It always waits for approval and is marked "Added after the trip". |
| Approvals were hidden in tiles and lists. | **Needs your approval** at the top of the home screen: bills (approve in one tap, picking the account for office-paid ones), enquiries, and vehicle-check problems on running trips. |
| The home screen built every figure (money, GPS, documents, activity) before it showed anything. | Phones show Today first; the figures load only when "Fleet, money, GPS and documents" is opened. On a computer they load just after the page opens. History on trips, bookings and bills also loads only when opened. |
| GPS report and route history were 12-column tables on a phone. | Phones get one line per day (km bar, driving time, over-speed / no-duty / idle tags) and the day's route as a timeline of drives and stops. Tables stay on computers. |
| No list of hotels and restaurants. | **Hotels & restaurants** (sidebar): contact, phone, town, address (placed on Google Maps) and tie-up terms. Shown on bookings and on the driver's duty when the trip passes through their town, and on the trip planner when within 5 km of the planned road, with the hotels near each night halt. |
| Booking page crowded on phones. | The assign form folds away once a vehicle is assigned; the header actions get their own row; "No quote or invoice yet" replaces a misleading "Paid in excess". |

Also: a "Send trip summary" WhatsApp button on a finished trip (when, km, extras at actuals).

Next, if wanted: bill photo reading (amount and date from the photo), per-trip fuel economy on the trip sheet, partner bookings (hotel rooms per trip) and commission tracking.

### Feeling like an app (23 Dec 2026)

A full native rewrite was weighed and not taken: MOVO has 188 routes and 141 screens with no API, and every feature would then be built twice (and a third time for iOS). Instead the Android app (a Trusted Web Activity) was made to behave like one:

| Web-view tell | Change |
|---|---|
| A tap showed nothing until the next page arrived, then the page swapped at once. | A thin bar shows at the top the moment a link or form is tapped; pages fade into each other with the header and tab bar staying put (cross-document view transitions, Chrome 126+). |
| No alerts outside the app; email is off on the server. | **Alerts on the phone** (web push): the driver hears of a new duty; whoever approves bills hears of a driver's bill; reviewers hear of a new enquiry. Every bell notification (GPS, documents, service) also goes to the phone. Turned on per phone from the home screen, My duties, or Account & security. App 1.3 shows them as MOVO, under the app's own notification permission. |
| No internet page. | Already there (public/offline.html through public/sw.js). |

Next, if drivers still lose bills or odometer photos on weak signal: a native driver app (7 screens, 13 actions) that keeps entries on the phone and sends them when the signal returns. The office stays on the web.

### Bills outside a trip, partner categories (23 Dec 2026)

- **Drivers' bills outside a trip** (diesel between trips, a wash, a puncture): My expenses → "Add a bill", with the day (up to 14 days back), the vehicle and the bill photo. It waits for approval like any bill; approved, it is the vehicle's cost and, when the driver paid, money the office owes the driver. The office's own form already took costs with no trip ("No trip (vehicle or office cost)").
- **Partner categories**: Hotels & restaurants now has kinds of place in four groups (stays, food, things to do, for the vehicle), pre-filled from Kerala Tourism's classes (homestay, serviced villa, houseboat, Ayurveda centre) and the usual booking-site types (resort, apartment, cottage, hostel, camp...), plus workshops, tyre shops and fuel stations for the vehicle. The business adds, renames, regroups or hides its own (Hotels & restaurants → Categories). Stays show near night halts on trip plans.

### Income and expense categories (23 Dec 2026)

- **Categories** (Money → By category → Categories, or Expenses → Categories): one list of expense and income categories. Expenses start with the 11 built-in kinds on their old lines in the books (toll and parking still share "Toll and parking"); income starts with Trip income (where invoices post too), Commission (hotels, partners), Vehicle hire to other operators and Other income. The business adds its own of either type; each new one gets its own account (expense 6000+, income 4500+), renamed with it. Hidden categories leave the forms; what is recorded under them stays.
- **Record income** (Money → Income): category, amount, date, the cash / bank / UPI account it came into, optional customer or partner, trip and vehicle, note and a photo. Booked at once; "Remove" reverses its entry and keeps the record.
- **Report by category** (Money → By category): income and expenses of any period, for one vehicle or driver, with CSV. Built from the books, so the totals equal profit and loss; approved bills and recorded income count under their own category, so toll and parking show apart even though they share a line, and a bill moved to another category moves with its reversal.
