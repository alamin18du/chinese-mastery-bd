# Chinese Mastery BD

বাংলা ও ইংরেজিতে চীনা ভাষা শেখার প্ল্যাটফর্ম। HSK 3.0, লেভেল ১–৩।

| ফোল্ডার | কী আছে |
|---|---|
| `backend/` | Laravel 13 API, MySQL 8, Redis |
| `frontend/` | Next.js 16 ওয়েবসাইট: শিক্ষার্থী ও অ্যাডমিন |
| `deploy/` | Nginx, Supervisor, ব্যাকআপ ও রিলিজ স্ক্রিপ্ট |
| `docs/` | সব নথি |

**আগে পড়ুন:** [`docs/STATUS.md`](docs/STATUS.md)। কী তৈরি, কী বাকি, আর চালুর আগে আপনাকে কী করতে হবে, সব সেখানে আছে।

## নিজের কম্পিউটারে চালানো

লাগবে: PHP 8.3 (mbstring, intl, pdo_mysql, redis, gd, zip, bcmath), Composer, Node.js 22, MySQL 8, Redis।

```bash
# 1. ডাটাবেস (MySQL-এ)
CREATE DATABASE cmbd;
CREATE USER 'cmbd'@'localhost' IDENTIFIED BY 'your-password';
GRANT ALL ON cmbd.* TO 'cmbd'@'localhost';
GRANT ALL ON cmbd_test.* TO 'cmbd'@'localhost';

# 2. API
cd backend
composer install
cp .env.example .env            # DB_PASSWORD ও INTERNAL_API_KEY লিখুন
php artisan key:generate
php artisan migrate --seed      # HSK 1–3-এর সব কনটেন্টসহ, এক মিনিটের কম লাগে
php artisan storage:link
php artisan cmbd:create-admin you@example.com
php artisan serve               # http://localhost:8000
php artisan queue:work          # আলাদা টার্মিনালে, ইমেইল পাঠানোর জন্য

# 3. ওয়েবসাইট
cd frontend
npm install
cp .env.example .env.local      # একই INTERNAL_API_KEY লিখুন
npm run dev                     # http://localhost:3000
```

লোকাল অবস্থায় ইমেইল যায় `backend/storage/logs/`-এ, আর পেমেন্টের জন্য নকল গেটওয়ে থাকে।

## বাকি নথি

- [STATUS.md](docs/STATUS.md): অবস্থা, বাকি কাজ, ঝুঁকি ও সিদ্ধান্ত
- [DEPLOYMENT.md](docs/DEPLOYMENT.md): নিজের সার্ভারে (VPS) বসানো
- [VERCEL.md](docs/VERCEL.md): Vercel-এ বসানো
- [ADMIN_GUIDE.md](docs/ADMIN_GUIDE.md): অ্যাডমিন ব্যবহারের নিয়ম
- [ARCHITECTURE.md](docs/ARCHITECTURE.md), [ERD.md](docs/ERD.md), [schema.sql](docs/schema.sql), [API.md](docs/API.md), [DESIGN_SYSTEM.md](docs/DESIGN_SYSTEM.md), [TESTING.md](docs/TESTING.md)
