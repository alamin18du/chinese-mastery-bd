export type Text = Record<string, string>;
export type Audio = { url: string; origin: "native_speaker" | "human" | "synthetic"; voice: string | null } | null;
export type Provenance = { headword: string; reviewed: boolean; source: string | null };
export type Word = { id: number; hanzi: string; traditional: string | null; pinyin: string; pos: string[] | null; meaning: Text; level: number; audio: Audio; locked: boolean; saved?: boolean; card?: string | null };
export type Sentence = { id: number; zh: string; pinyin: string; text: Text; audio: Audio; reviewed?: boolean };
export type Page<T> = { data: T[]; meta: { page: number; pages: number; total: number; per_page?: number } };
export type Option = { zh?: string; py?: string; bn?: string; en?: string };
export type Practice = { id: number; type: "choice" | "order" | "text"; stem_zh: string | null; prompt: Text; options: Option[] | null };
export type Level = { number: number; stage: number; name: string; open: boolean; counts: { vocabulary: number; characters: number; grammar: number } | null; curriculum: string };
export type Bootstrap = {
  settings: { beta_notice?: boolean; support_email?: string; analytics_id?: string; referral_reward_days?: number; speech_match_min_rank?: number; business_details?: Record<string, string> };
  counts: { words: number; grammar: number; characters: number; lessons: number; sentences: number };
  levels: Level[]; faqs: { question: Text; answer: Text }[]; testimonials: { student_name: string; detail: string | null; quote: string }[];
};
export type User = {
  id: number; name: string; email: string; verified: boolean; locale: string; referral_code: string; two_factor: boolean; roles: string[]; permissions: string[]; rank: number;
  plan: { code: string; name: string; status?: string; ends_at?: string };
  profile: { level: number | null; country: string | null; timezone: string; currency: "BDT" | "USD"; daily_goal: number; new_cards_per_day: number; bio: string | null };
};
export type Plan = { code: string; name: string; rank: number; summary: Text; features: Record<string, string[]>; prices: { id: number; currency: string; interval: string; amount: number }[] };
export type Course = { slug: string; level: number; title: Text; summary: Text; lessons: number; completed: number; counts: Level["counts"] };
