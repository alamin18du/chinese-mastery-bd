# Architecture

```mermaid
flowchart LR
  B[Browser] -->|HTTPS| N[Nginx]
  N -->|/api, /sanctum| P[Laravel 13 on PHP-FPM]
  N -->|pages| W[Next.js 16]
  W -->|public content, shared key| P
  P --> M[(MySQL 8)]
  P --> R[(Redis: sessions, cache, queue)]
  P --> S[Local or S3 storage]
  Q[Queue worker] --> R
  Q --> E[SMTP]
  P <-->|server to server| G[SSLCOMMERZ, bKash, Stripe]
```

One domain serves everything, so sign-in cookies stay HttpOnly and first-party.

## Folders

```
backend/app/
  Admin/            Resources.php describes every manageable module; RecordStore.php reads, saves, versions and moves them
  Http/Controllers/ Auth, Learn, Billing, Admin
  Http/Middleware/  account status, permissions, admin two-step sign-in, headers, error language
  Models/           one class per table
  Services/         SRS scheduler, test attempts, access rules, import, TOTP, settings
  Services/Payments one class per gateway, PaymentService, SubscriptionService
  Support/          pinyin, money, shared columns
backend/database/   migrations, seeders, data (HSK content as JSON)
backend/tests/      PHPUnit
frontend/app/       addresses only: /[locale]/(site) and /[locale]/admin
frontend/views/     what each page shows
frontend/components shared interface parts
frontend/lib/       API client, languages, sign-in, speech
frontend/messages/  interface text in en, bn, zh-CN, zh-TW
frontend/tests/     Playwright
```

## Key decisions

- **Curriculum versions.** Words and grammar belong to a curriculum (`HSK3.0`, edition `2025-11`). HSK 2.0 would be another curriculum, never a mix.
- **Access.** Every paid item has `access_rank` (0 free, 1 basic, 2 premium, 3 pro). `Entitlements` compares it with the learner's running subscriptions on every request. The website only shows the result.
- **Rendering.** Public pages are rendered on the server as a guest sees them, which search engines can read. The browser then loads the learner's own version.
- **Admin from one description.** Adding a field to `Resources.php` adds it to validation, lists and forms. No page needs to change.
- **Review state.** `status` says whether an item is public. `human_verified_at` says whether a person checked it. Editing clears the second one.

## Payment flow

```mermaid
sequenceDiagram
  Learner->>API: checkout (price, gateway, idempotency key)
  API->>Gateway: open session
  API-->>Learner: provider's page
  Learner->>Gateway: pays
  Gateway->>API: browser return and webhook, in any order
  API->>Gateway: is this payment valid?
  API->>API: lock, compare amount and currency, open plan once
```

A browser return never opens a plan by itself. A wrong amount goes to an administrator. Card data never reaches this system.

Upgrades start at once and unused days are converted by price. A lower plan starts when the higher one ends. A full refund takes back the days it bought.

## Security

Bcrypt passwords, HttpOnly encrypted sessions, CSRF tokens, bound SQL parameters, no raw HTML from the database, rate limits, permission checks on every admin route, required two-step sign-in with replay protection for staff, private voice recordings, file type checks, signed links, CSP, audit log, spreadsheet formula guard in exports.

## Growing to HSK 4–9

1. Set the level to published in the admin area.
2. Import words, grammar, texts and questions.
3. Create the course and its lessons, review, publish.

The level lists in the website (`LevelSelect` in `frontend/views/words.tsx`, `views/account.tsx`, `views/flashcards.tsx`) hold 1–3 and need the new numbers. The database does not change.
