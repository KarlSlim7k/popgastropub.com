# AGENTS.md — POP Perote

> Project context for AI coding agents: OpenCode, Claude Code, Gemini, Codex.
> Last updated: December 2026

---

## Project Overview

**POP Perote** is a full-stack web application for a sushi restaurant in Perote, Veracruz, Mexico. The site serves as a sales tool, customer loyalty platform, staff motivation system, and CFDI invoicing module.

**Restaurant:** POP Perote | Justo Sierra No. 11, Col. Amado Nervo, Perote, Veracruz
**Phone:** 282-825-32-43 | **Google Rating:** 4.4 ★
**Hours:** Mon/Wed-Thu 14:00-21:30, Fri-Sat 14:00-22:00, Sun 14:00-21:00, **Tuesday: CLOSED**
**Specialties:** Sushi (40+ rolls), Wings (10 sauces), Boneless, Crepes, Snacks
**Ordering System:** Internal online ordering (delivery & pickup via POP Perote) + temporary secondary FoodBooking link (togglable from `/admin/configuracion`)
**Social:** Facebook @pop.perote (5.2K), Instagram @pop_perote, TikTok

### Scope Clarification (Updated December 2026)

**POP Perote (this platform)** now manages internal online orders for **delivery** and **in-store pickup**, in addition to loyalty, CFDI invoicing, promotions, reservations, and staff motivation:
- **Internal online ordering (`/menu` → cart → checkout → `/pedido/[folio]` & `/mis-pedidos`):** Supports both guests (no login required, tracked by `folio` + 64-char `tracking_token`) and authenticated clients (`Sanctum` optional). All pricing, modifier extras, shipping zones, and operating hours (`America/Mexico_City`, Tuesdays closed, emergency `recepcion_activa` toggle) are enforced exclusively in Laravel (`PedidoPricingService`, `RestaurantScheduleService`, `PedidoController`).
- **Delivery zones in Perote (configurable no-code in `/admin/configuracion`):** Centro y Fortaleza de San Carlos (min. $0.00 MXN), Col. El Sabinal / Sur de Perote (min. $150.00 MXN), Los Molinos / Sierra de Agua (min. $250.00 MXN); configurable shipping fees per zone.
- **Offline-only payments:** `efectivo` (with optional `pago_con` to calculate change), `transferencia` SPEI (bank details + mandatory receipt upload stored on private `'local'` disk and streamed only to `mesero`/`admin` via `/api/staff/pedidos/{id}/comprobante`, blocking progression to `en_camino`/`entregado` until staff validates payment), and `terminal` (physical terminal at delivery/counter). No online card gateways.
- **Real-time POS & 58mm thermal printing (`/staff/pedidos`, `/admin/pedidos`):** Lightweight 5s cursor polling + Web Push VAPID + Web Audio chime + silent 58mm ticket printing for USB thermal printer `POS-5890U` (`<ThermalTicket />` + `@media print` / Chrome-Edge `--kiosk-printing`).
- **Modular No-Code Menu CRUD (`/admin/gestion-menu`, `/staff/menu`):** Visual category manager (`menu_categorias`), modifier group builder (`grupos_opciones`), and quick availability/online toggles. **`GET /api/menu` and POP Bar Stars waiter ranking remain strictly scoped to beverage sales** (`Producto::BEVERAGE_CATEGORIES`, in-restaurant). Food items never contribute to waiter ranking.
- **Customer loyalty (POP Points):** Online orders placed by logged-in users automatically credit POP Points idempotently (`puntos_acreditados_at` + `lockForUpdate()`) when the order reaches `entregado` (`PuntosService::asignarPuntosPorPedido`), complementing in-restaurant QR ticket redemptions.
- **FoodBooking link:** Kept only as a temporary discrete secondary link on `/menu` (togglable via `mostrar_enlace_foodbooking` in `/admin/configuracion`). `/orden` still 301 redirects to `/menu`, while `/admin/pedidos` now hosts the live POS board.

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Frontend | Next.js 15+ (App Router), React 19, TypeScript |
| Styling | Tailwind CSS |
| Animations | Framer Motion + GSAP |
| Backend | PHP + Laravel (REST API) |
| Database | MySQL / MariaDB |
| Auth | Laravel Breeze + Laravel Sanctum |
| Hosting | Hostinger VPS with Docker + Dokploy + Cloudflare |
| Domain | popgastropub.com |

---

## Golden Rules

```
1. SQL        → ALWAYS use prepared statements (PDO/Laravel Query Builder), NEVER concatenate
2. CORS       → ONLY in Laravel middleware, NEVER in .htaccess
3. API URL    → ONLY in frontend config (env variable NEXT_PUBLIC_API_URL)
4. API Routes → ONLY in routes/api.php in Laravel
5. Responses  → ALWAYS use Laravel API Resources / Response::json()
6. Auth       → Laravel Sanctum tokens, NEVER from request body
7. Deploy     → Hostinger VPS with Docker + Dokploy; push to repo triggers auto-deploy via Dokploy (90-120s); NEVER deploy manually to VPS unless explicitly instructed
8. Colors     → ONLY use POP palette: #F2C777, #F2C894, #D96725, #732817, #0D0D0D
9. Secrets    → NEVER commit .env, ALWAYS use environment variables
10. Images    → ALWAYS use next/image with defined width/height
11. Stitch UI → When transferring HTML from Google Stitch Text-to-UI, DO NOT save as .html in /public. Instead, directly convert it into JSX/TSX React components within frontend/app or frontend/components (convert class→className, fix self-closing tags, migrate Tailwind config colors and inline styles).
12. No Docs   → NEVER generate .md documentation files after completing operations. Only document when explicitly requested by the user.
```

---

## System Roles

`cliente` | `mesero` | `admin`

---

## Project Modules

1. **Landing Page** — Hero with video, promos, menu, loyalty teaser, testimonials, location
2. **Menu & Online Ordering** — Modular food & beverage catalog (`GET /api/pedidos/catalogo`), modifiers (`grupos_opciones`), guest/auth checkout, real-time order tracking (`/pedido/[folio]`), plus `GET /api/menu` strictly for beverage ranking and temporary secondary FoodBooking link
3. **Promotions** — Active promos, weekly calendar, FOMO
4. **POP Points** — Loyalty system with tiers (Fan → Lover → VIP → Elite)
5. **CFDI Invoicing** — Ticket upload, tax data, manual review/status tracking by admin + accountant email
6. **POP Bar Stars** — Internal waiter ranking by beverage sales
7. **Admin & POS Panel** — Dashboard, live POS order board & 58mm thermal printing (`/admin/pedidos`, `/staff/pedidos`), modular no-code menu/category/modifier CRUD (`/admin/gestion-menu`), promos/users/waiters/invoices/settings (`/admin/configuracion`)
8. **Location & Contact** — Map, hours, WhatsApp, reservations
9. **Two-Factor Authentication (2FA)** — TOTP-based login second factor (`TwoFactorController`, `two_factor_secret`/`two_factor_enabled` on `User`)
10. **Push Notifications** — Web Push (VAPID) for order/factura status updates (`PushNotificationController`, `SendPushNotification` job)
11. **QR Ticket Redemption** — In-restaurant tickets signed with `QrSignatureService`, redeemed for POP Points and waiter credit (`TicketRedeemController`, `Staff/TicketGeneratorController`, `TicketValidator`)
12. **Referral Program** — Referral codes, pending/confirmed referrals, bonus points (`ReferralController`)
13. **Social Auth** — Login/registration via Google, Facebook and X (Twitter) OAuth2 (`SocialAuthController`)
14. **Online Ordering & Thermal POS** — Delivery/pickup order workflow (`PedidoController`, `StaffPedidoController`, `PedidoPricingService`, `PedidoConfigService`, `RestaurantScheduleService`, `PedidoNotificationService`, `ThermalTicket`)

---

## Architecture

```
┌─────────────────┐         ┌─────────────────┐         ┌─────────────────┐
│   Cloudflare    │  HTTPS  │   Dokploy       │  HTTP   │   Next.js       │
│   (CDN/WAF)     │ ──────► │   (Traefik)     │ ──────► │   (Frontend)    │
│                 │ ◄────── │                 │ ◄────── │   Docker        │
└─────────────────┘         └────────┬────────┘         └─────────────────┘
                                     │
                                     ▼
                            ┌─────────────────┐
                            │   Nginx         │
                            │   (Reverse      │
                            │    Proxy)       │
                            └────────┬────────┘
                                     │
               ┌─────────────────────┼─────────────────────┐
               │                     │                     │
               ▼                     ▼                     ▼
        ┌──────────────┐    ┌──────────────┐    ┌──────────────┐
        │   Laravel    │    │   MariaDB    │    │   Scheduler  │
        │   (Backend)  │    │   (Database) │    │   (Cron)     │
        │   PHP-FPM    │    │              │    │              │
        └──────────────┘    └──────────────┘    └──────────────┘
```

### Infrastructure
- **VPS:** Hostinger VPS (IP: 76.13.123.24)
- **OS:** Linux (Docker + Dokploy)
- **Reverse Proxy:** Nginx inside Docker → Traefik (Dokploy) → Cloudflare
- **Containers:** frontend (Next.js), backend (Laravel PHP-FPM), nginx, mariadb, scheduler
- **Domains:** `popgastropub.com` (frontend), `api.popgastropub.com` (backend)
- **SSL:** Let's Encrypt via Traefik (managed by Dokploy)

---

## Proposed File Structure

```
pop_web/
├── frontend/                          ← Next.js 15 (App Router)
│   ├── app/
│   │   ├── (public)/
│   │   │   ├── page.tsx               ← Landing
│   │   │   ├── menu/
│   │   │   ├── promociones/
│   │   │   ├── facturacion/
│   │   │   └── ubicacion/
│   │   ├── (auth)/
│   │   │   ├── login/
│   │   │   └── registro/
│   │   ├── (dashboard)/
│   │   │   ├── puntos/                ← POP Points
│   │   │   └── mis-facturas/
│   │   ├── (staff)/
│   │   │   └── ranking/               ← POP Bar Stars
│   │   ├── (admin)/
│   │   │   ├── dashboard/
│   │   │   ├── menu/
│   │   │   ├── promociones/
│   │   │   ├── facturacion/
│   │   │   ├── usuarios/
│   │   │   └── meseros/
│   │   └── layout.tsx
│   ├── components/
│   │   ├── ui/                        ← Base components
│   │   ├── menu/                      ← Product cards
│   │   ├── fidelidad/                 ← POP Points
│   │   ├── facturacion/               ← Ticket upload, forms
│   │   └── ranking/                   ← POP Bar Stars
│   ├── lib/
│   │   ├── api.ts                     ← fetch wrapper to Laravel API
│   │   └── utils/
│   └── public/
│       ├── images/
│       └── videos/
│
├── backend/                           ← Laravel API
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/
│   │   │   ├── Middleware/
│   │   │   └── Resources/
│   │   ├── Models/
│   │   ├── Services/
│   │   │   ├── FacturaAccountantMailer.php  ← Sends ticket + datos fiscales to accountant
│   │   │   ├── QrSignatureService.php       ← Signs/validates ticket & 2FA QR codes
│   │   │   ├── TicketValidator.php          ← Validates redeemed ticket QRs (4 layers)
│   │   │   ├── TicketStorage.php            ← Resolves ticket file disk/path
│   │   │   ├── LoyaltyConfig.php            ← Reads loyalty Settings (cached)
│   │   │   └── PuntosService.php            ← POP Points awarding logic
│   │   └── Jobs/
│   │       ├── SendFacturaToAccountant.php  ← Async dispatch to FacturaAccountantMailer
│   │       └── SendPushNotification.php     ← Async Web Push delivery
│   ├── routes/
│   │   ├── api.php                    ← REST API routes
│   │   └── web.php                    ← Only if Laravel admin views needed
│   ├── config/
│   ├── database/
│   │   ├── migrations/
│   │   └── seeders/
│   └── .env
│
├── docs/
│   ├── POP_WEB.md                     ← General and technical proposal
│   └── planteamiento-web-pop-perote.md
│
└── .opencode/
    └── skills/                        ← Specialized skills
```

---

## Environment Variables

### Frontend (.env.local)
```dotenv
NEXT_PUBLIC_API_URL="https://api.popgastropub.com/api"
NEXT_PUBLIC_FOODBOOKING_COMPANY_UID="04f4d10b-2c07-4411-895d-4437eb890919"
NEXT_PUBLIC_FOODBOOKING_RESTAURANT_UID="499ca112-e4ea-46f4-8990-47d5b58748ae"
```

### Backend (.env)
```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.popgastropub.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pop_perote
DB_USERNAME=pop_user
DB_PASSWORD=<real_password>

SANCTUM_STATEFUL_DOMAINS=popgastropub.com
SESSION_DOMAIN=.popgastropub.com

MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=mail.popgastropub.com
MAIL_PORT=587
MAIL_AUTO_TLS=true
MAIL_VERIFY_PEER=false
MAIL_USERNAME=noreply@popgastropub.com
MAIL_PASSWORD=<mailcow_password>
MAIL_FROM_ADDRESS=noreply@popgastropub.com
MAIL_FROM_NAME="POP Perote"
FACTURACION_EMAIL=facturacion@popgastropub.com
FACTURACION_CC=

RESEND_API_KEY=                          # Resend API key (separate account/domain from MAIL_*, newsletter only)
RESEND_FROM_ADDRESS=noticias@popgastropub.com
RESEND_FROM_NAME="POP Perote"
RESEND_NEWSLETTER_SEGMENT_ID=ff1c78e8-286e-4bca-959c-a19e542edb4b   # "Newsletter Subscribers" segment

QR_SECRET=                   # 64+ chars, signs ticket & 2FA QR codes — NEVER rotate live secrets
VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=

GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=
FACEBOOK_CLIENT_ID=
FACEBOOK_CLIENT_SECRET=
FACEBOOK_REDIRECT_URI=
X_CLIENT_ID=
X_CLIENT_SECRET=
X_REDIRECT_URI=
```

---

## POP Color Palette

| Color | Hex | Usage |
|-------|-----|-------|
| Gold | `#F2C777` | Primary accents, CTAs |
| Light Gold | `#F2C894` | Secondary accents |
| Orange | `#D96725` | Highlights, badges |
| Dark Brown | `#732817` | Text, dark elements |
| Black | `#0D0D0D` | Backgrounds, primary text |

---

## Key Integrations

- **Internal Online Ordering & Thermal POS:** Hybrid guest/Sanctum checkout (`/menu` → `/pedido/[folio]`), private SPEI receipt storage, 5s POS polling (`/staff/pedidos` & `/admin/pedidos`), and silent 58mm thermal printing (`POS-5890U` USB via `@media print` / `--kiosk-printing`)
- **FoodBooking:** Discrete temporary secondary link on `/menu` (togglable from `/admin/configuracion`)
- **Social Auth:** Google, Facebook and X (Twitter) OAuth2 login/registration (`SocialAuthController`)
- **Web Push (VAPID):** Push notifications for order/factura status updates
- **Google Maps:** Location embed
- **Analytics:** Google Analytics 4 + Hotjar

---

## Loyalty System — POP Points

### Tiers
| Tier | Points | Benefits |
|------|--------|----------|
| POP Fan | 0-499 | Basic promos, points per purchase |
| POP Lover | 500-1,499 | +10% pts, monthly exclusive promo, free birthday drink |
| POP VIP | 1,500-2,999 | +25% pts, free roll every 5 visits, early promo access |
| POP Elite | 3,000+ | +50% pts, priority table reservation, events invite, 1 free buffet/month |

### Point Earning
| Action | Points |
|--------|--------|
| First registration | 50 pts (welcome bonus) |
| Per order | 1 pt per $10 MXN spent |
| Check-in at restaurant | 25 pts per visit |
| Google review | 100 pts (with proof) |
| Refer a friend | 200 pts (when friend makes first order) |
| Low-traffic day order | 2x points |
| Birthday | 150 pts automatic |
| Social media share | 30 pts |

---

## Waiter Ranking — POP Bar Stars

> Points are earned exclusively from **beverage sales** (cocktails, premium drinks, pitchers, bottles, combos). Food items do NOT contribute to the ranking.

| Action | Points |
|--------|--------|
| Sell 1 cocktail/margarita | 10 pts |
| Sell 1 premium drink | 15 pts |
| Sell 1 pitcher/shared | 25 pts |
| Full bottle sale | 50 pts |
| Food + drink combo | 20 pts |
| Upselling (drink upgrade) | 15 pts |
| Best customer rating (waiter mention) | 30 pts |
| "Drink of the month" special | 2x points |

---

## CFDI Invoicing Notes

- **CFDI 4.0** — only valid version since April 1, 2023
- **Required fields:** RFC, exact Name/Razón Social (must match SAT records), Tax Regime, CFDI Usage, Postal Code
- **Real flow (no PAC integration):**
  1. Customer uploads ticket + datos fiscales (`FacturaController::store`).
  2. `SendFacturaToAccountant` job (queued) calls `FacturaAccountantMailer`, which emails the ticket and fiscal data to `FACTURACION_EMAIL`/`FACTURACION_CC`. Failed sends are retried via `facturas:retry-accountant-emails` (scheduled every minute).
  3. Accountant stamps the CFDI externally and the admin updates the `Factura.estado` manually from the admin panel.
- **States:** `recibida` → `en_proceso` → `enviada_contadores` → `completada` | `rechazada` (each transition logged in `FacturaStatusLog` and notified to the client by email + push)
- **Important:** System must NOT auto-reject late requests — human decision required (admin + accountant)

---

## Documentation

- `docs/POP_WEB.md` — Full technical and business proposal
- `docs/planteamiento-web-pop-perote.md` — Detailed project plan
- `docs/prompt-google-stitch-interfaces.md` — UI design prompts
- `.opencode/skills/` — Specialized agent skills
