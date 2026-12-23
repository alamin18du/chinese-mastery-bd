# সার্ভারে বসানো

**সাধারণ cPanel হোস্টিংয়ে চলবে না।** Redis, Node.js ও সব সময় চালু থাকা প্রক্রিয়া লাগে। একটি VPS নিন: Ubuntu 24.04, অন্তত ২ CPU ও ৪ GB RAM।

## ১. প্যাকেজ

```bash
apt update && apt install -y nginx mysql-server redis-server supervisor certbot python3-certbot-nginx unzip composer \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-intl php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath php-redis
curl -fsSL https://deb.nodesource.com/setup_22.x | bash - && apt install -y nodejs
rm -f /etc/nginx/sites-enabled/default
```

## ২. ডাটাবেস ও কোড

README-র মতো ডাটাবেস বানান। কোড রাখুন `/var/www/chinese-mastery-bd`-তে।

## ৩. `backend/.env`

```ini
APP_ENV=production
APP_DEBUG=false
LOG_LEVEL=info
APP_URL=https://example.com
FRONTEND_URL=https://example.com
SANCTUM_STATEFUL_DOMAINS=example.com
SESSION_SECURE_COOKIE=true
SANDBOX_GATEWAY=false
INTERNAL_API_KEY=          # openssl rand -hex 32
DB_PASSWORD=
MAIL_MAILER=smtp           # এবং MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS
```

তারপর `php artisan key:generate`। এই `APP_KEY`-র কপি নিরাপদে রাখুন। হারালে দুই ধাপে সাইন ইনের তথ্য আর খোলা যাবে না।

`frontend/.env.local`:

```ini
API_INTERNAL_URL=http://127.0.0.1:8000
NEXT_PUBLIC_SITE_URL=https://example.com
INTERNAL_API_KEY=          # একই মান
```

## ৪. ওয়েব সার্ভার

```bash
certbot certonly --nginx -d example.com -d www.example.com
cp deploy/nginx/chinese-mastery-bd.conf /etc/nginx/conf.d/      # ডোমেইন বদলান
cp deploy/supervisor/chinese-mastery-bd.conf /etc/supervisor/conf.d/   # INTERNAL_API_KEY বসান
chown -R www-data:www-data backend/storage backend/bootstrap/cache
nginx -t && systemctl reload nginx
```

`/etc/php/8.3/fpm/php.ini`-তে `upload_max_filesize=20M`, `post_max_size=25M` ও `memory_limit=256M` দিন। Nginx আগে চালু করতে হবে, কারণ ওয়েবসাইট বিল্ডের সময় API থেকে কনটেন্ট পড়ে।

## ৫. রিলিজ (প্রতিটি আপডেটেও এটিই)

```bash
deploy/backup.sh           # আপডেটের আগে
deploy/release.sh
chown -R www-data:www-data backend/storage backend/bootstrap/cache
supervisorctl reread && supervisorctl update && supervisorctl restart cmbd-web cmbd-queue
php backend/artisan cmbd:create-admin you@example.com
```

## ৬. নিয়মিত কাজ (`crontab -e`)

```cron
* * * * * cd /var/www/chinese-mastery-bd/backend && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * /var/www/chinese-mastery-bd/deploy/backup.sh >> /var/log/cmbd-backup.log 2>&1
```

ব্যাকআপ অন্য জায়গায়ও কপি করুন। ফেরত আনতে: `zcat db-….sql.gz | mysql cmbd` এবং `tar -xzf files-….tar.gz -C backend/storage`।

## ৭. পেমেন্ট

| গেটওয়ে | `.env` | তাদের প্যানেলে যা দেবেন |
|---|---|---|
| SSLCOMMERZ | `SSLCOMMERZ_STORE_ID`, `SSLCOMMERZ_STORE_PASSWORD`, `SSLCOMMERZ_LIVE` | IPN: `https://example.com/api/v1/webhooks/sslcommerz` |
| bKash | `BKASH_APP_KEY`, `BKASH_APP_SECRET`, `BKASH_USERNAME`, `BKASH_PASSWORD`, `BKASH_LIVE` | লাগলে callback: `https://example.com/api/v1/payments/bkash/return` |
| Stripe | `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | `https://example.com/api/v1/webhooks/stripe`, ঘটনা `checkout.session.completed` |

`LIVE=false` রেখে sandbox-এ একটি পেমেন্ট, একটি বাতিল ও একটি রিফান্ড করে দেখুন। তারপর `true` করুন। `.env` বদলালে `php artisan config:cache` চালান।

## ৮. স্টোরেজ ও নজরদারি

- S3-ধরনের স্টোরেজ: `composer require league/flysystem-aws-s3-v3`, তারপর `MEDIA_DISK=s3` ও `AWS_*`। ফ্রন্টএন্ডে `NEXT_PUBLIC_MEDIA_ORIGIN` দিয়ে আবার বিল্ড করুন।
- সার্ভার চালু আছে কি না: `https://example.com/api/v1/bootstrap`-এ একটি uptime সেবা বসান।
- ভুলের লগ: `backend/storage/logs/`, `/var/log/cmbd-*.log`।
