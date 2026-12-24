# Testing

## Server: 55 tests

Runs on MySQL 8 with the real content.

```bash
cd backend
mysql -uroot -e "CREATE DATABASE cmbd_test"
php artisan config:clear
php artisan test            # about 2 minutes
vendor/bin/pint --test      # code style
```

| File | Covers |
|---|---|
| `PureLogicTest` | card scheduling, RFC 6238 sign-in codes, pinyin |
| `AuthTest` | register, confirm, sign in, reset, two steps, deletion, rate limit |
| `LearningTest` | official counts, every answer key, search, paid content, tests, cards, recordings, certificates |
| `BillingTest` | checkout, repeats, renewal, upgrade, refund, coupons, all gateways with simulated providers |
| `AdminTest` | permissions, every module saved and read back, review flow, import, export, undo |

## Browser: 9 tests

```bash
cd backend && php artisan db:seed --class=DemoSeeder    # demo accounts, never in production
php artisan serve & php artisan queue:work &
cd ../frontend && npm run build && npm start &
npx playwright install chromium && npm run test:e2e
```

They change the local database, so do not run them on a server with real people.

The full student and administrator journeys, 22 pages at three widths, WCAG A and AA rules in light and dark mode, and search engine output.

## Vercel container

`.github/workflows/vercel-check.yml` runs on every push. It builds the API container, goes through first-run setup on TiDB, and runs the server tests on TiDB.
