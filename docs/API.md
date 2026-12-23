# API

Base address: `/api/v1`. JSON in, JSON out. The lists below are generated from the routes in the code.

## Rules

- **Sign-in:** the website uses an HttpOnly session cookie (Laravel Sanctum). Call `GET /sanctum/csrf-cookie` once, then send the `XSRF-TOKEN` cookie value in the `X-XSRF-TOKEN` header with every POST, PUT, PATCH and DELETE.
- **Lists** return `data` and `meta` (`page`, `pages`, `total`). Use `page` and `per_page` (100 at most).
- **Language:** text fields are objects such as `{"en": "...", "bn": "..."}`. Send `X-Locale` to get error messages in that language.
- **Limits:** 240 requests a minute per account or address, 6 sign-in tries a minute per email, 10 checkouts a minute.

| Status | Meaning |
|---|---|
| 401 | Not signed in |
| 402 | Needs a higher plan. `required_plan` names it |
| 403 | No permission, email not confirmed, or `code: two_factor_setup_required` |
| 409 | Already done, for example a submitted test or a reviewed card |
| 419 | CSRF token missing or old |
| 422 | Wrong input. `errors` lists the fields |
| 429 | Too many requests |

## Main examples

```http
GET  /words?level=1&topic=3&pos=verb&sort=pinyin&page=2
GET  /dictionary?q=laoshi

POST /flashcards                 {"lesson": "L1-01"}  or  {"word_ids": [1, 2]}  or  {"level": 1, "count": 20}
POST /flashcards/12/review       {"rating": "good", "duration_ms": 4200}

POST /tests/hsk-1-mock-1/attempts            -> {"id": 7}
PUT  /attempts/7/answers         {"question_id": 55, "response": 2}
     response: option number from 0 (choice), list of piece numbers (order), or text
POST /attempts/7/submit                      -> score, sections, answers and explanations

POST /billing/checkout           {"price_id": 9, "gateway": "sslcommerz", "coupon": null, "idempotency_key": "<random, 16+ characters>"}
     -> {"reference": "...", "redirect": "https://..."}
```

Correct answers are never sent before an attempt is submitted.


## Content

| Method | Path | Who | Handler |
|---|---|---|---|
| GET | `/announcements` | Everyone | announcements |
| GET | `/articles` | Everyone | articles |
| GET | `/articles/{slug}` | Everyone | showArticle |
| GET | `/bootstrap` | Everyone | bootstrap |
| GET | `/certificates/{serial}` | Everyone | verifyCertificate |
| GET | `/characters` | Everyone | characters |
| GET | `/characters/{hanzi}` | Everyone | showCharacter |
| GET | `/courses` | Everyone | courses |
| GET | `/courses/{slug}` | Everyone | showCourse |
| GET | `/dictation` | Everyone | dictation |
| GET | `/dictionary` | Everyone | words |
| GET | `/grammar` | Everyone | grammar |
| GET | `/grammar/{id}` | Everyone | showGrammar |
| GET | `/lessons/{code}` | Everyone | showLesson |
| GET | `/pages/{slug}` | Everyone | showPage |
| GET | `/pinyin` | Everyone | pinyin |
| GET | `/plans` | Everyone | plans |
| GET | `/posts` | Everyone | posts |
| GET | `/posts/{slug}` | Everyone | showPost |
| POST | `/questions/{id}/check` | Everyone | checkAnswer |
| GET | `/sitemap` | Everyone | sitemap |
| GET | `/speaking` | Everyone | speaking |
| GET | `/tests` | Everyone | tests |
| GET | `/tests/{slug}` | Everyone | showTest |
| GET | `/topics` | Everyone | topics |
| GET | `/words` | Everyone | words |
| GET | `/words/daily` | Everyone | dailyWords |
| GET | `/words/random` | Everyone | randomWord |
| GET | `/words/{id}` | Everyone | showWord |
| GET | `/writing` | Everyone | writing |

## Accounts

| Method | Path | Who | Handler |
|---|---|---|---|
| DELETE | `/auth/account` | Signed in | deleteAccount |
| POST | `/auth/forgot-password` | Everyone | forgotPassword |
| POST | `/auth/login` | Everyone | login |
| POST | `/auth/logout` | Signed in | logout |
| GET | `/auth/me` | Everyone | me |
| POST | `/auth/password` | Signed in | changePassword |
| PATCH | `/auth/profile` | Signed in | updateProfile |
| POST | `/auth/register` | Everyone | register |
| POST | `/auth/resend-verification` | Signed in | resendVerification |
| POST | `/auth/reset-password` | Everyone | resetPassword |
| POST | `/auth/two-factor` | Everyone | twoFactorChallenge |
| POST | `/auth/two-factor/confirm` | Signed in | twoFactorConfirm |
| POST | `/auth/two-factor/disable` | Signed in | twoFactorDisable |
| POST | `/auth/two-factor/setup` | Signed in | twoFactorSetup |
| GET | `/auth/verify-email/{id}/{hash}` | Everyone | verifyEmail |

## Learner

| Method | Path | Who | Handler |
|---|---|---|---|
| GET | `/attempts` | Confirmed account | history |
| GET | `/attempts/{id}` | Confirmed account | show |
| PUT | `/attempts/{id}/answers` | Confirmed account | answer |
| POST | `/attempts/{id}/submit` | Confirmed account | submit |
| GET | `/flashcards` | Confirmed account | queue |
| POST | `/flashcards` | Confirmed account | add |
| GET | `/flashcards/stats` | Confirmed account | stats |
| DELETE | `/flashcards/{id}` | Confirmed account | remove |
| POST | `/flashcards/{id}/review` | Confirmed account | review |
| POST | `/me/bookmarks` | Confirmed account | toggleBookmark |
| GET | `/me/certificates` | Confirmed account | certificates |
| POST | `/me/certificates` | Confirmed account | claimCertificate |
| GET | `/me/dashboard` | Confirmed account | dashboard |
| POST | `/me/progress` | Confirmed account | saveProgress |
| GET | `/me/recordings` | Confirmed account | recordings |
| POST | `/me/recordings` | Confirmed account | storeRecording |
| DELETE | `/me/recordings/{id}` | Confirmed account | deleteRecording |
| GET | `/me/recordings/{id}/audio` | Confirmed account | playRecording |
| GET | `/me/referrals` | Confirmed account | referrals |
| POST | `/me/writing` | Confirmed account | saveWriting |
| POST | `/tests/{slug}/attempts` | Confirmed account | start |

## Billing

| Method | Path | Who | Handler |
|---|---|---|---|
| GET | `/billing` | Confirmed account | overview |
| POST | `/billing/checkout` | Confirmed account | checkout |
| POST | `/billing/coupon` | Confirmed account | checkCoupon |
| GET | `/billing/payments/{reference}` | Confirmed account | show |
| POST | `/billing/payments/{reference}/manual` | Confirmed account | submitManual |
| POST | `/billing/subscriptions/{id}/cancel` | Confirmed account | cancel |
| GET, POST | `/payments/{gateway}/return` | Everyone | gatewayReturn |
| POST | `/webhooks/{gateway}` | Everyone | webhook |

## Admin

| Method | Path | Who | Handler |
|---|---|---|---|
| POST | `/admin/audio-upload` | Admin (by module) | uploadAudio |
| GET | `/admin/export/{type}` | Admin (`import.run`) | export |
| GET | `/admin/imports` | Admin (`import.run`) | index |
| POST | `/admin/imports` | Admin (`import.run`) | preview |
| POST | `/admin/imports/{batch}/commit` | Admin (`import.run`) | commit |
| POST | `/admin/imports/{batch}/rollback` | Admin (`import.run`) | rollback |
| GET | `/admin/logs` | Admin (`logs.view`) | logs |
| GET | `/admin/overview` | Admin | overview |
| GET | `/admin/payments` | Admin (`billing.view`) | payments |
| GET | `/admin/payments/export` | Admin (`billing.view`) | exportPayments |
| POST | `/admin/payments/{payment}/decision` | Admin (`billing.manage`) | decidePayment |
| POST | `/admin/payments/{payment}/refunds` | Admin (`billing.manage`) | refund |
| GET | `/admin/records/{key}` | Admin (by module) | index |
| POST | `/admin/records/{key}` | Admin (by module) | save |
| GET | `/admin/records/{key}/options` | Admin (by module) | options |
| POST | `/admin/records/{key}/transition` | Admin (by module) | transition |
| GET | `/admin/records/{key}/{id}` | Admin (by module) | show |
| PUT | `/admin/records/{key}/{id}` | Admin (by module) | save |
| DELETE | `/admin/records/{key}/{id}` | Admin (by module) | destroy |
| POST | `/admin/records/{key}/{id}/restore/{version}` | Admin (by module) | restore |
| GET | `/admin/reports` | Admin (`reports.view`) | reports |
| GET | `/admin/roles` | Admin (`users.manage`) | roles |
| PUT | `/admin/roles/{role}` | Admin (`roles.manage`) | updateRole |
| GET | `/admin/schema` | Admin (by module) | schema |
| GET | `/admin/settings` | Admin (`settings.manage`) | settings |
| PUT | `/admin/settings` | Admin (`settings.manage`) | updateSettings |
| GET | `/admin/subscriptions` | Admin (`billing.view`) | subscriptions |
| GET | `/admin/users` | Admin (`users.manage`) | users |
| GET | `/admin/users/{id}` | Admin (`users.manage`) | showUser |
| PATCH | `/admin/users/{id}` | Admin (`users.manage`) | updateUser |
| POST | `/admin/users/{id}/password-reset` | Admin (`users.manage`) | sendReset |
| POST | `/admin/users/{id}/subscriptions` | Admin (`billing.manage`) | grantPlan |

`{key}` in the admin record routes is one of the modules in `backend/app/Admin/Resources.php`. `GET /admin/schema` returns every field, rule and choice.
