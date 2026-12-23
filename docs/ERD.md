# Database ERD

Generated from the real MySQL 8 schema: 70 application tables and 113 foreign keys. The full SQL is in `schema.sql`. Migrations are in `backend/database/migrations`.

The diagrams show in GitHub, GitLab and any Mermaid viewer.

**Design notes**

- `content_translations`, `content_versions`, `content_reviews`, `lesson_contents`, `user_progress` and `bookmarks` point at several kinds of content through a type and an ID. MySQL cannot check such links, so the application does.
- HSK 4–9 need new rows only: levels 4–9 already exist as drafts. HSK 2.0 would be a second row in `curricula`, so the two standards never mix.
- A new language is new rows in the translation tables.
- Money is stored as whole poisha or cents (`*_minor`), with its currency.
- Payments cannot be deleted through users or prices (`RESTRICT`).


## Accounts and access

```mermaid
erDiagram
  users {
    bigint id PK
    varchar name
    varchar email UK
    timestamp email_verified_at
    varchar password
    varchar status
    varchar locale
    varchar referral_code UK
    bigint referred_by FK
    text two_factor_secret
    text two_factor_recovery_codes
    timestamp two_factor_confirmed_at
    bigint two_factor_last_step
    timestamp last_login_at
    varchar remember_token
  }
  user_profiles {
    bigint id PK
    bigint user_id FK
    bigint current_level_id FK
    char country
    varchar timezone
    char currency
    smallint daily_goal
    smallint new_cards_per_day
    varchar bio
  }
  roles {
    bigint id PK
    varchar name UK
    varchar label
  }
  permissions {
    bigint id PK
    varchar name UK
    varchar label
  }
  role_permissions {
    bigint role_id PK
    bigint permission_id PK
  }
  user_roles {
    bigint user_id PK
    bigint role_id PK
  }
  activity_logs {
    bigint id PK
    bigint user_id FK
    varchar action
    varchar subject_type
    bigint subject_id
    json details
    varchar ip_address
  }
  system_settings {
    bigint id PK
    varchar key UK
    json value
    tinyint is_public
  }
  sessions {
    varchar id PK
    bigint user_id
    varchar ip_address
    text user_agent
    longtext payload
    int last_activity
  }
  password_reset_tokens {
    varchar email PK
    varchar token
  }
  personal_access_tokens {
    bigint id PK
    varchar tokenable_type
    bigint tokenable_id
    text name
    varchar token UK
    text abilities
    timestamp last_used_at
    timestamp expires_at
  }
  users ||--o{ activity_logs : user_id
  permissions ||--o{ role_permissions : permission_id
  roles ||--o{ role_permissions : role_id
  levels ||--o{ user_profiles : current_level_id
  users ||--o{ user_profiles : user_id
  roles ||--o{ user_roles : role_id
  users ||--o{ user_roles : user_id
  users ||--o{ users : referred_by
```

## Curriculum and courses

```mermaid
erDiagram
  content_sources {
    bigint id PK
    varchar code UK
    varchar name
    varchar url
    varchar license
  }
  curricula {
    bigint id PK
    varchar code UK
    varchar name
    varchar standard
    varchar edition
    varchar status
    tinyint is_default
    bigint content_source_id FK
  }
  levels {
    bigint id PK
    bigint curriculum_id FK
    tinyint number
    tinyint stage
    varchar name
    varchar status
    json official_counts
    json exam_spec
  }
  topics {
    bigint id PK
    bigint level_id FK
    varchar code UK
    varchar theme_zh
    varchar name_zh
    text items_zh
  }
  courses {
    bigint id PK
    bigint level_id FK
    varchar slug UK
    int position
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  lessons {
    bigint id PK
    bigint course_id FK
    varchar code UK
    int position
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  lesson_contents {
    bigint id PK
    bigint lesson_id FK
    varchar contentable_type
    bigint contentable_id
    int position
  }
  communication_tasks {
    bigint id PK
    bigint level_id FK
    varchar code UK
    varchar type_zh
    text description_zh
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  content_translations {
    bigint id PK
    varchar translatable_type
    bigint translatable_id
    varchar locale
    varchar field
    text value
  }
  content_versions {
    bigint id PK
    varchar versionable_type
    bigint versionable_id
    int version
    json snapshot
    bigint user_id FK
  }
  content_reviews {
    bigint id PK
    varchar reviewable_type
    bigint reviewable_id
    bigint reviewer_id FK
    varchar from_status
    varchar to_status
    text note
  }
  content_sources ||--o{ communication_tasks : content_source_id
  users ||--o{ communication_tasks : human_verified_by
  levels ||--o{ communication_tasks : level_id
  users ||--o{ content_reviews : reviewer_id
  users ||--o{ content_versions : user_id
  content_sources ||--o{ courses : content_source_id
  users ||--o{ courses : human_verified_by
  levels ||--o{ courses : level_id
  content_sources ||--o{ curricula : content_source_id
  lessons ||--o{ lesson_contents : lesson_id
  content_sources ||--o{ lessons : content_source_id
  courses ||--o{ lessons : course_id
  users ||--o{ lessons : human_verified_by
  curricula ||--o{ levels : curriculum_id
  levels ||--o{ topics : level_id
```

## Learning content

```mermaid
erDiagram
  words {
    bigint id PK
    bigint curriculum_id FK
    bigint level_id FK
    varchar code UK
    int sequence
    varchar simplified
    varchar traditional
    tinyint sense_number
    varchar pinyin
    varchar pinyin_search
    json parts_of_speech
    bigint audio_file_id FK
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  word_translations {
    bigint id PK
    bigint word_id FK
    varchar locale
    varchar meaning
    varchar origin
  }
  word_relations {
    bigint word_id PK
    bigint related_word_id PK
    varchar type PK
  }
  topic_word {
    bigint topic_id PK
    bigint word_id PK
  }
  example_sentences {
    bigint id PK
    bigint level_id FK
    varchar code UK
    varchar kind
    varchar simplified
    varchar pinyin
    bigint audio_file_id FK
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  sentence_translations {
    bigint id PK
    bigint example_sentence_id FK
    varchar locale
    varchar text
    varchar origin
  }
  sentence_word {
    bigint word_id PK
    bigint example_sentence_id PK
    tinyint position
  }
  characters {
    bigint id PK
    bigint level_id FK
    varchar code UK
    int sequence
    varchar hanzi UK
    json pinyin
    varchar radical
    tinyint stroke_count
    tinyint writing_level
    json stroke_data
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  character_word {
    bigint character_id PK
    bigint word_id PK
  }
  grammar_points {
    bigint id PK
    bigint curriculum_id FK
    bigint level_id FK
    varchar code UK
    int sequence
    varchar category
    varchar subcategory
    varchar pattern
    varchar pinyin
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  grammar_translations {
    bigint id PK
    bigint grammar_point_id FK
    varchar locale
    varchar title
    text explanation
    varchar structure
    text usage_rules
    varchar origin
  }
  grammar_examples {
    bigint id PK
    bigint grammar_point_id FK
    bigint example_sentence_id FK
    varchar type
    int position
  }
  grammar_mistakes {
    bigint id PK
    bigint grammar_point_id FK
    varchar wrong
    varchar correct
  }
  grammar_relations {
    bigint grammar_point_id PK
    bigint related_id PK
  }
  reading_articles {
    bigint id PK
    bigint level_id FK
    varchar slug UK
    varchar type
    varchar title_zh
    varchar title_pinyin
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  reading_sentences {
    bigint id PK
    bigint reading_article_id FK
    int position
    varchar speaker
    varchar simplified
    varchar pinyin
    json tokens
    bigint audio_file_id FK
  }
  speaking_prompts {
    bigint id PK
    bigint level_id FK
    varchar code UK
    varchar question_zh
    varchar question_pinyin
    varchar sample_zh
    varchar sample_pinyin
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  writing_prompts {
    bigint id PK
    bigint level_id FK
    varchar code UK
    json keywords
    text model_zh
    text model_pinyin
    int suggested_length
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  pinyin_units {
    bigint id PK
    varchar kind
    varchar symbol
    varchar group
    int position
    json examples
  }
  audio_files {
    bigint id PK
    varchar disk
    varchar path
    varchar mime
    bigint size
    int duration_ms
    varchar origin
    varchar voice
    varchar transcript
    varchar license
    varchar status
    bigint uploaded_by FK
  }
  users ||--o{ audio_files : uploaded_by
  characters ||--o{ character_word : character_id
  words ||--o{ character_word : word_id
  content_sources ||--o{ characters : content_source_id
  users ||--o{ characters : human_verified_by
  levels ||--o{ characters : level_id
  audio_files ||--o{ example_sentences : audio_file_id
  content_sources ||--o{ example_sentences : content_source_id
  users ||--o{ example_sentences : human_verified_by
  levels ||--o{ example_sentences : level_id
  example_sentences ||--o{ grammar_examples : example_sentence_id
  grammar_points ||--o{ grammar_examples : grammar_point_id
  grammar_points ||--o{ grammar_mistakes : grammar_point_id
  content_sources ||--o{ grammar_points : content_source_id
  curricula ||--o{ grammar_points : curriculum_id
  users ||--o{ grammar_points : human_verified_by
  levels ||--o{ grammar_points : level_id
  grammar_points ||--o{ grammar_relations : grammar_point_id
  grammar_points ||--o{ grammar_relations : related_id
  grammar_points ||--o{ grammar_translations : grammar_point_id
  content_sources ||--o{ reading_articles : content_source_id
  users ||--o{ reading_articles : human_verified_by
  levels ||--o{ reading_articles : level_id
  audio_files ||--o{ reading_sentences : audio_file_id
  reading_articles ||--o{ reading_sentences : reading_article_id
  example_sentences ||--o{ sentence_translations : example_sentence_id
  example_sentences ||--o{ sentence_word : example_sentence_id
  words ||--o{ sentence_word : word_id
  content_sources ||--o{ speaking_prompts : content_source_id
  users ||--o{ speaking_prompts : human_verified_by
  levels ||--o{ speaking_prompts : level_id
  topics ||--o{ topic_word : topic_id
  words ||--o{ topic_word : word_id
  words ||--o{ word_relations : related_word_id
  words ||--o{ word_relations : word_id
  words ||--o{ word_translations : word_id
  audio_files ||--o{ words : audio_file_id
  content_sources ||--o{ words : content_source_id
  curricula ||--o{ words : curriculum_id
  users ||--o{ words : human_verified_by
  levels ||--o{ words : level_id
  content_sources ||--o{ writing_prompts : content_source_id
  users ||--o{ writing_prompts : human_verified_by
  levels ||--o{ writing_prompts : level_id
```

## Tests and progress

```mermaid
erDiagram
  questions {
    bigint id PK
    bigint level_id FK
    varchar code UK
    varchar skill
    varchar type
    varchar format
    text stem_zh
    text stem_pinyin
    json audio_script
    bigint audio_file_id FK
    json options
    json answer
    varchar questionable_type
    bigint questionable_id
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  tests {
    bigint id PK
    bigint level_id FK
    bigint lesson_id FK
    varchar slug UK
    varchar kind
    varchar skill
    int duration_seconds
    int random_count
    tinyint pass_percent
    varchar status
    tinyint access_rank
    varchar verification_status
    bigint content_source_id FK
    bigint human_verified_by FK
    timestamp human_verified_at
    int version
  }
  test_questions {
    bigint id PK
    bigint test_id FK
    bigint question_id FK
    varchar section
    int position
    smallint points
  }
  test_attempts {
    bigint id PK
    bigint user_id FK
    bigint test_id FK
    varchar status
    json question_set
    timestamp started_at
    timestamp expires_at
    timestamp submitted_at
    int score
    int max_score
    json breakdown
  }
  test_answers {
    bigint id PK
    bigint test_attempt_id FK
    bigint question_id FK
    json response
    tinyint is_correct
    smallint points
  }
  flashcards {
    bigint id PK
    bigint user_id FK
    bigint word_id FK
    varchar state
    tinyint step
    decimal ease
    int interval_days
    int repetitions
    int lapses
    timestamp due_at
    timestamp last_reviewed_at
  }
  flashcard_reviews {
    bigint id PK
    bigint flashcard_id FK
    bigint user_id FK
    varchar rating
    varchar state_before
    int interval_before
    int interval_after
    decimal ease_after
    int duration_ms
    timestamp reviewed_at
  }
  user_progress {
    bigint id PK
    bigint user_id FK
    varchar trackable_type
    bigint trackable_id
    varchar skill
    varchar status
    tinyint percent
    timestamp completed_at
  }
  daily_activities {
    bigint id PK
    bigint user_id FK
    date day
    int activities
    int reviews
  }
  bookmarks {
    bigint id PK
    bigint user_id FK
    varchar bookmarkable_type
    bigint bookmarkable_id
  }
  speaking_recordings {
    bigint id PK
    bigint user_id FK
    bigint speaking_prompt_id FK
    varchar disk
    varchar path
    varchar mime
    int size
    varchar transcript
    tinyint match_percent
  }
  writing_submissions {
    bigint id PK
    bigint user_id FK
    bigint writing_prompt_id FK
    text body
  }
  certificates {
    bigint id PK
    bigint user_id FK
    bigint course_id FK
    varchar serial UK
    varchar holder_name
    timestamp issued_at
  }
  users ||--o{ bookmarks : user_id
  courses ||--o{ certificates : course_id
  users ||--o{ certificates : user_id
  users ||--o{ daily_activities : user_id
  flashcards ||--o{ flashcard_reviews : flashcard_id
  users ||--o{ flashcard_reviews : user_id
  users ||--o{ flashcards : user_id
  words ||--o{ flashcards : word_id
  audio_files ||--o{ questions : audio_file_id
  content_sources ||--o{ questions : content_source_id
  users ||--o{ questions : human_verified_by
  levels ||--o{ questions : level_id
  speaking_prompts ||--o{ speaking_recordings : speaking_prompt_id
  users ||--o{ speaking_recordings : user_id
  questions ||--o{ test_answers : question_id
  test_attempts ||--o{ test_answers : test_attempt_id
  tests ||--o{ test_attempts : test_id
  users ||--o{ test_attempts : user_id
  questions ||--o{ test_questions : question_id
  tests ||--o{ test_questions : test_id
  content_sources ||--o{ tests : content_source_id
  users ||--o{ tests : human_verified_by
  lessons ||--o{ tests : lesson_id
  levels ||--o{ tests : level_id
  users ||--o{ user_progress : user_id
  users ||--o{ writing_submissions : user_id
  writing_prompts ||--o{ writing_submissions : writing_prompt_id
```

## Business and website

```mermaid
erDiagram
  plans {
    bigint id PK
    varchar code UK
    varchar name
    tinyint rank UK
    tinyint is_active
  }
  plan_prices {
    bigint id PK
    bigint plan_id FK
    char currency
    varchar interval
    bigint amount_minor
    tinyint is_active
  }
  subscriptions {
    bigint id PK
    bigint user_id FK
    bigint plan_id FK
    varchar status
    timestamp starts_at
    timestamp ends_at
    timestamp cancelled_at
    timestamp reminded_at
    varchar origin
  }
  payments {
    bigint id PK
    char reference UK
    bigint user_id FK
    bigint plan_price_id FK
    bigint subscription_id FK
    bigint coupon_id FK
    varchar idempotency_key
    varchar gateway
    varchar status
    char currency
    bigint subtotal_minor
    bigint discount_minor
    bigint amount_minor
    int days_granted
    varchar gateway_session
    varchar transaction_id
    json gateway_data
    varchar invoice_number UK
    timestamp paid_at
  }
  payment_events {
    bigint id PK
    varchar gateway
    varchar event_key
    bigint payment_id FK
    varchar outcome
    json payload
  }
  refunds {
    bigint id PK
    bigint payment_id FK
    bigint amount_minor
    varchar status
    varchar reason
    varchar gateway_reference
    bigint processed_by FK
  }
  coupons {
    bigint id PK
    varchar code UK
    varchar campaign
    varchar type
    bigint value
    char currency
    bigint plan_id FK
    int max_redemptions
    int per_user_limit
    timestamp starts_at
    timestamp ends_at
    tinyint is_active
  }
  coupon_redemptions {
    bigint id PK
    bigint coupon_id FK
    bigint user_id FK
    bigint payment_id FK
  }
  referral_rewards {
    bigint id PK
    bigint referrer_id FK
    bigint referred_id FK
    bigint payment_id FK
    int days
  }
  blog_posts {
    bigint id PK
    varchar slug UK
    bigint author_id FK
    varchar status
    timestamp published_at
  }
  pages {
    bigint id PK
    varchar slug UK
    varchar status
  }
  faqs {
    bigint id PK
    int position
    varchar status
  }
  testimonials {
    bigint id PK
    varchar student_name
    varchar detail
    varchar quote
    tinyint consent_confirmed
    varchar status
  }
  announcements {
    bigint id PK
    varchar audience
    varchar status
    timestamp starts_at
    timestamp ends_at
  }
  import_batches {
    bigint id PK
    bigint user_id FK
    varchar type
    varchar filename
    varchar path
    varchar status
    int total_rows
    int valid_rows
    int duplicate_rows
    int error_rows
    json errors
    json created_records
    json updated_records
  }
  users ||--o{ blog_posts : author_id
  coupons ||--o{ coupon_redemptions : coupon_id
  payments ||--o{ coupon_redemptions : payment_id
  users ||--o{ coupon_redemptions : user_id
  plans ||--o{ coupons : plan_id
  users ||--o{ import_batches : user_id
  payments ||--o{ payment_events : payment_id
  coupons ||--o{ payments : coupon_id
  plan_prices ||--o{ payments : plan_price_id
  subscriptions ||--o{ payments : subscription_id
  users ||--o{ payments : user_id
  plans ||--o{ plan_prices : plan_id
  payments ||--o{ referral_rewards : payment_id
  users ||--o{ referral_rewards : referred_id
  users ||--o{ referral_rewards : referrer_id
  payments ||--o{ refunds : payment_id
  users ||--o{ refunds : processed_by
  plans ||--o{ subscriptions : plan_id
  users ||--o{ subscriptions : user_id
```
