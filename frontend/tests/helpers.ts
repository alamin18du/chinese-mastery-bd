import { execFileSync } from "node:child_process";
import { createHmac } from "node:crypto";
import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import type { Page } from "@playwright/test";

export const BACKEND = process.env.BACKEND_DIR ?? join(__dirname, "../../backend");

/** Newest link of the wanted kind in the mail log, or an empty text. */
export function mailLink(kind: "verify-email" | "reset-password"): string {
  const dir = join(BACKEND, "storage/logs");
  const text = readdirSync(dir).filter((f) => f.endsWith(".log")).sort().map((f) => readFileSync(join(dir, f), "utf8")).join("\n");
  const all = [...text.matchAll(new RegExp(`http://[^\\s"<>()]*/${kind}\\?[^\\s"<>()\\]]+`, "g"))];
  return all.at(-1)?.[0].replaceAll("&amp;", "&") ?? "";
}

export const tinker = (code: string) => execFileSync("php", ["artisan", "tinker", "--execute", code], { cwd: BACKEND, encoding: "utf8" }).trim();

export function totp(secret: string, offset = 0): string {
  const bits = [...secret].map((c) => "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567".indexOf(c).toString(2).padStart(5, "0")).join("");
  const key = Buffer.from(bits.match(/.{8}/g)!.map((b) => parseInt(b, 2)));
  const step = Buffer.alloc(8);
  step.writeBigInt64BE(BigInt(Math.floor(Date.now() / 30000) + offset));
  const h = createHmac("sha1", key).update(step).digest();
  return String((h.readUInt32BE(h[19] & 15) & 0x7fffffff) % 1_000_000).padStart(6, "0");
}

export async function signIn(page: Page, email: string, password = "demo-pass-123") {
  await page.goto("/en/login");
  await page.getByLabel("Email", { exact: true }).fill(email);
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.locator("main").getByRole("button", { name: "Sign in" }).click();
}
