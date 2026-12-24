<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Chinese Mastery BD: প্রথম সেটআপ</title>
<style nonce="{{ $nonce }}">
:root { color-scheme: light dark }
body { font: 17px/1.6 system-ui, "Noto Sans Bengali", sans-serif; max-width: 34rem; margin: 0 auto; padding: 1.5rem 1.25rem 4rem }
h1 { font-size: 1.5rem; line-height: 1.3 }
label { display: block; margin-top: 1rem; font-weight: 600 }
small { display: block; font-weight: 400 }
input, button { font: inherit; width: 100%; box-sizing: border-box; padding: .7rem .8rem; border-radius: .5rem; border: 1px solid #767676 }
button { margin-top: 1.5rem; background: #b3261e; color: #fff; border: 0; font-weight: 600 }
button:disabled { opacity: .55 }
li.now { font-weight: 700 }
li.ok::after { content: " ✓" }
.bad { border-left: 4px solid #b3261e; padding: .2rem .9rem }
[hidden] { display: none }
</style>
</head>
<body>
<h1>প্রথম সেটআপ</h1>
@if ($problem)
<p class="bad">ডাটাবেসে সংযোগ হচ্ছে না। Vercel-এর Settings → Environment Variables-এ <code>DATABASE_URL</code> ঠিক আছে কি না দেখুন, তারপর Redeploy করুন।</p>
@elseif ($done)
<p>সেটআপ শেষ। এই পাতার আর কোনো কাজ নেই।</p>
<p><a href="/bn/login">সাইন ইন করুন</a></p>
@else
<p>এখানে ডাটাবেসে টেবিল ও HSK 1–3-এর কনটেন্ট বসবে এবং আপনার অ্যাডমিন অ্যাকাউন্ট খুলবে। কয়েক মিনিট লাগতে পারে। শেষ না হওয়া পর্যন্ত পাতাটি খোলা রাখুন।</p>
<form id="f">
<label>APP_SECRET<small>Vercel-এ যে গোপন লেখাটি দিয়েছেন</small><input name="secret" type="password" autocomplete="off" required minlength="32"></label>
<label>আপনার নাম<input name="name" autocomplete="name" required maxlength="100"></label>
<label>ইমেইল<input name="email" type="email" autocomplete="username" required></label>
<label>অ্যাডমিন পাসওয়ার্ড<small>কমপক্ষে ১২ অক্ষর, ইংরেজি অক্ষর ও সংখ্যা মিলিয়ে</small><input name="password" type="password" autocomplete="new-password" required minlength="12"></label>
<button>শুরু করুন</button>
</form>
<ol id="steps" hidden>
@foreach ($steps as $s)
<li data-step="{{ $s }}">{{ ['tables' => 'টেবিল', 'access' => 'রোল ও অনুমতি', 'settings' => 'সেটিংস', 'plans' => 'প্ল্যান', 'hsk' => 'শব্দ, হানজি, ব্যাকরণ ও লেসন', 'questions' => 'প্রশ্নব্যাংক ও মক টেস্ট', 'pages' => 'সাইটের পাতা', 'admin' => 'আপনার অ্যাডমিন অ্যাকাউন্ট'][$s] }}</li>
@endforeach
</ol>
<p id="msg" role="status"></p>
<script nonce="{{ $nonce }}">
const f = document.getElementById('f'), steps = document.getElementById('steps'), msg = document.getElementById('msg'), button = f.querySelector('button');
async function run(step) {
  const r = await fetch('/api/v1/setup', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Locale': 'bn' }, body: JSON.stringify({ step, ...Object.fromEntries(new FormData(f)) }) });
  const d = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(d.errors ? Object.values(d.errors).flat().join(' ') : (d.message || 'HTTP ' + r.status));
}
f.addEventListener('submit', async (e) => {
  e.preventDefault();
  button.disabled = true;
  msg.className = ''; msg.textContent = '';
  try {
    await run('check');
    steps.hidden = false;
    for (const li of steps.children) {
      if (li.className === 'ok') continue;
      li.className = 'now';
      await run(li.dataset.step);
      li.className = 'ok';
    }
    f.hidden = true;
    msg.innerHTML = 'সব শেষ। <a href="/bn/login">সাইন ইন করুন</a>, তারপর অ্যাডমিন এলাকায় ঢুকতে দুই ধাপের সাইন ইন চালু করুন।';
  } catch (err) {
    msg.className = 'bad';
    msg.textContent = 'থেমে গেছে: ' + err.message + ' ঠিক করে আবার “শুরু করুন” চাপুন, যেখানে থেমেছে সেখান থেকে চলবে।';
    button.disabled = false;
  }
});
</script>
@endif
</body>
</html>
