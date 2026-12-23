import AxeBuilder from "@axe-core/playwright";
import { expect, test } from "@playwright/test";

const PAGES = ["", "/courses", "/courses/hsk-1", "/lessons/L1-01", "/vocabulary", "/vocabulary/1", "/grammar", "/grammar/1", "/reading/read-1-001", "/listening", "/speaking", "/writing", "/hanzi", "/pinyin", "/dictionary", "/exams", "/exams/hsk-1-mock-1", "/pricing", "/blog", "/login", "/register", "/about"];

for (const [name, width] of [["phone", 360], ["tablet", 768], ["desktop", 1280]] as const) {
  test(`no page scrolls sideways or logs errors on a ${name}`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 });
    const errors: string[] = [];
    page.on("pageerror", (e) => errors.push(`${page.url()} ${e.message}`));
    page.on("console", (m) => { if (m.type() === "error") errors.push(`${page.url()} ${m.text()}`); });
    for (const p of PAGES) {
      await page.goto(`/bn${p}`, { waitUntil: "networkidle" });
      expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), p).toBeLessThanOrEqual(0);
    }
    expect(errors).toEqual([]);
  });
}

for (const theme of ["light", "dark"] as const) {
  test(`accessibility rules hold in ${theme} mode`, async ({ page }) => {
    await page.emulateMedia({ colorScheme: theme, reducedMotion: "reduce" });
    const found: string[] = [];
    for (const p of PAGES) {
      await page.goto(`/en${p}`, { waitUntil: "networkidle" });
      const r = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa"]).analyze();
      for (const v of r.violations) found.push(`${p || "/"} ${v.id}: ${v.nodes.slice(0, 2).map((n) => `${n.target} ${n.any[0]?.message ?? ""}`).join(" | ")}`);
    }
    expect(found).toEqual([]);
  });
}

test("search engines get translated pages, canonical links and a sitemap", async ({ page, request }) => {
  await page.goto("/bn/vocabulary/1");
  await expect(page.locator("html")).toHaveAttribute("lang", "bn");
  expect(await page.title()).toContain("爱");
  expect(await page.locator("link[rel=canonical]").getAttribute("href")).toContain("/bn/vocabulary/1");
  expect(await page.locator("link[hreflang]").count()).toBe(5);
  const map = await (await request.get("/sitemap.xml")).text();
  expect(map.match(/<loc>/g)!.length).toBeGreaterThan(1900);
  expect(await (await request.get("/robots.txt")).text()).toContain("Disallow: /*/admin");
  expect((await request.get("/en/vocabulary/99999999")).status()).toBe(404);
  for (const probe of ["/.env", "/wp-login.php", "/en/nothing-here"]) expect((await request.get(probe)).status(), probe).toBe(404);
  expect((await request.get("/og.png")).status()).toBe(200);
  const r = await request.get("/pricing", { maxRedirects: 0, headers: { "accept-language": "bn-BD,bn" } });
  expect(r.headers().location).toContain("/bn/pricing");
});
