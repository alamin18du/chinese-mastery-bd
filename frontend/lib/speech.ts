"use client";
import type { Audio } from "./types";

let voices: SpeechSynthesisVoice[] = [];
export const speechSupported = () => typeof window !== "undefined" && "speechSynthesis" in window;

/** Chinese voices on this device. Some browsers fill the list a moment after the page opens. */
export function chineseVoices(): Promise<SpeechSynthesisVoice[]> {
  if (!speechSupported()) return Promise.resolve([]);
  const read = () => (voices = speechSynthesis.getVoices().filter((v) => /^(zh|cmn)/i.test(v.lang) && !/hk|yue/i.test(v.lang)));
  if (read().length) return Promise.resolve(voices);
  return new Promise((done) => {
    const finish = () => { clearTimeout(timer); done(read()); };
    const timer = setTimeout(finish, 1500);
    speechSynthesis.addEventListener("voiceschanged", finish, { once: true });
  });
}

const store = (k: string, v?: string) => {
  try {
    if (v !== undefined) localStorage.setItem(k, v);
    return localStorage.getItem(k);
  } catch {
    return null;
  }
};
export const getRate = () => Number(store("speech-rate")) || 0.9;
export const setRate = (r: number) => store("speech-rate", String(r));
export const getVoice = () => store("speech-voice") ?? "";
export const setVoice = (name: string) => store("speech-voice", name);

let player: HTMLAudioElement | null = null;
export function stopSpeaking() {
  player?.pause();
  if (speechSupported()) speechSynthesis.cancel();
}

/** Plays a recording when there is one, otherwise the device's synthetic voice. Resolves false if neither works. */
export async function play(lines: string | { t: string; s?: string }[], audio?: Audio): Promise<boolean> {
  stopSpeaking();
  if (audio) {
    player = new window.Audio(audio.url);
    player.playbackRate = getRate() / 0.9;
    try {
      await player.play();
      return true;
    } catch {
      /* fall through to the device voice */
    }
  }
  const list = voices.length ? voices : await chineseVoices();
  if (!list.length) return false;
  const main = list.find((v) => v.name === getVoice()) ?? list[0];
  const other = list.find((v) => v !== main) ?? main;
  const script = typeof lines === "string" ? [{ t: lines }] : lines;
  return new Promise((done) => {
    script.forEach((l, i) => {
      const u = new SpeechSynthesisUtterance(l.t);
      const second = "s" in l && l.s === "B";
      u.voice = second ? other : main;
      u.lang = u.voice.lang;
      u.rate = getRate();
      if (second && other === main) u.pitch = 0.8;
      if (i === script.length - 1) {
        u.onend = () => done(true);
        u.onerror = (e) => done(e.error === "canceled" || e.error === "interrupted");
      }
      speechSynthesis.speak(u);
    });
  });
}
