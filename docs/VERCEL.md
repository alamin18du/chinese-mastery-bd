# Vercel-এ বসানো

পুরো সাইট একটি Vercel প্রজেক্টে চলে: `frontend/` হলো Next.js ওয়েবসাইট, `backend/` হলো Laravel API (কনটেইনার)। কে কোন ঠিকানা সামলায় তা `vercel.json`-এ লেখা। ডাটাবেস Vercel-এ থাকে না, তাই MySQL-এর মতো চলা TiDB Cloud ব্যবহার করা হয়।

Vercel-এর Services ও Container দুটোই এখনো Beta।

## ১. ডাটাবেস

1. [tidbcloud.com](https://tidbcloud.com)-এ অ্যাকাউন্ট খুলে একটি **Starter** ডাটাবেস বানান। অঞ্চল: **Singapore (ap-southeast-1)**, কারণ সাইটও সিঙ্গাপুরে চলবে।
2. **Connect** চাপুন, পাসওয়ার্ড তৈরি করুন এবং সংযোগের লেখাটি নিন। দেখতে এমন:
   `mysql://xxxx.root:PASSWORD@gateway01.ap-southeast-1.prod.aws.tidbcloud.com:4000/test`

## ২. Vercel প্রজেক্ট

1. [vercel.com/new](https://vercel.com/new) থেকে `chinese-mastery-bd` রিপোটি **Import** করুন। Framework Preset **Services** থাকবে, Root Directory বদলাবেন না।
2. **Environment Variables**-এ দিন:

| নাম | মান |
|---|---|
| `DATABASE_URL` | ধাপ ১-এর সংযোগের লেখা |
| `APP_SECRET` | নিজের বানানো এলোমেলো লেখা, কমপক্ষে ৩২ অক্ষর। পাসওয়ার্ড ম্যানেজার দিয়ে বানান ও রেখে দিন |

3. **Deploy** চাপুন।

`APP_SECRET` পরে বদলালে সবাই সাইন আউট হবে এবং দুই ধাপের সাইন ইন আবার চালু করতে হবে।

## ৩. প্রথম সেটআপ

`https://আপনার-ঠিকানা/api/v1/setup` খুলে `APP_SECRET`, নাম, ইমেইল ও অ্যাডমিন পাসওয়ার্ড দিন। টেবিল ও কনটেন্ট বসে আপনার অ্যাকাউন্ট খুলবে। তার আগে সাইটের পাতা খুললে ত্রুটি দেখাবে, সেটাই স্বাভাবিক। অ্যাডমিন অ্যাকাউন্ট হয়ে গেলে পাতাটি নিজেই বন্ধ হয়ে যায়।

## ঐচ্ছিক সেটিংস

| কাজ | Environment Variables |
|---|---|
| ইমেইল পাঠানো | `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` |
| ফাইল রাখা (S3 বা Cloudflare R2) | `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_DEFAULT_REGION`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_URL`; বাইরের ঠিকানার অডিওর জন্য `NEXT_PUBLIC_MEDIA_ORIGIN` |
| নিজের ডোমেইন | `NEXT_PUBLIC_SITE_URL=https://example.com` |
| পেমেন্ট | `backend/.env.example`-এর `SSLCOMMERZ_*`, `BKASH_*`, `STRIPE_*` |
| দৈনিক কাজের সুরক্ষা | `CRON_SECRET`, যেকোনো এলোমেলো লেখা |

কোনো মান যোগ বা বদল করলে **Redeploy** করতে হয়।

## যা মনে রাখতে হবে

- **ইমেইল ছাড়া নতুন শিক্ষার্থী ইমেইল নিশ্চিত করতে পারবে না।** ড্যাশবোর্ড ও ফ্ল্যাশকার্ডের জন্য নিশ্চিত ইমেইল লাগে।
- **ফাইল রাখার জায়গা ছাড়া** ভয়েস রেকর্ডিং জমা ও Excel/CSV আমদানি বন্ধ থাকে। কারণ কনটেইনারের ডিস্ক যেকোনো সময় মুছে যায়।
- Vercel-এর বিনামূল্যের Hobby প্ল্যান শুধু ব্যক্তিগত, অবাণিজ্যিক ব্যবহারের জন্য। টাকা নেওয়া শুরু করলে Pro লাগবে।
- Hobby-তে নির্ধারিত কাজ দিনে একবার চলে। মেয়াদ শেষ হওয়া প্ল্যানের সুবিধা তবু সময়মতোই বন্ধ হয়, শুধু মনে করানোর বার্তা দিনে একবার যায়।
- কিছুক্ষণ কেউ না এলে প্রথম পাতা খুলতে কয়েক সেকেন্ড বেশি লাগতে পারে।
- নতুন migration এলে setup পাতা আর চালানো যায় না। নিজের কম্পিউটার থেকে `DB_URL` দিয়ে `php artisan migrate --force` চালান।
