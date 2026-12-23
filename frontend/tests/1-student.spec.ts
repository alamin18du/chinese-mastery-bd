import { expect, test } from "@playwright/test";
import { mailLink, tinker } from "./helpers";

test("a student registers, learns, takes a quiz, reviews cards and buys a plan", async ({ page }) => {
  const email = `student-${Date.now()}@demo.test`;
  const problems: string[] = [];
  const before = mailLink("verify-email");
  page.on("pageerror", (e) => problems.push(e.message));

  await test.step("register", async () => {
    await page.goto("/en/register");
    await page.getByLabel("Name", { exact: true }).fill("Test Student");
    await page.getByLabel("Email", { exact: true }).fill(email);
    await page.getByLabel("Password", { exact: true }).fill("learn-hsk-1");
    await page.getByLabel("Password again").fill("learn-hsk-1");
    await page.getByLabel("Start with").selectOption("1");
    await page.getByRole("checkbox").check();
    await page.getByRole("main").getByRole("button", { name: "Create account" }).click();
    await expect(page.getByRole("heading", { name: "Confirm your email" })).toBeVisible();
  });
  await test.step("verify the email address", async () => {
    await expect.poll(() => mailLink("verify-email"), { timeout: 20_000 }).not.toBe(before);
    await page.goto(mailLink("verify-email"));
    await expect(page.getByRole("heading", { name: "Email confirmed" })).toBeVisible();
  });
  await test.step("sign out and in again", async () => {
    await page.getByRole("banner").getByRole("button", { name: "Sign out" }).click();
    await expect(page.getByRole("banner").getByRole("link", { name: "Sign in" })).toBeVisible();
    await page.goto("/en/login");
    await page.getByLabel("Email", { exact: true }).fill(email);
    await page.getByLabel("Password", { exact: true }).fill("learn-hsk-1");
    await page.getByRole("main").getByRole("button", { name: "Sign in" }).click();
    await expect(page.getByRole("heading", { name: "Hello, Test Student" })).toBeVisible();
  });
  await test.step("choose the HSK level", async () => {
    await page.goto("/en/profile");
    await page.getByLabel("Current level").selectOption("1");
    await page.getByRole("button", { name: "Save" }).first().click();
    await expect(page.getByText("Profile saved")).toBeVisible();
  });
  await test.step("open a lesson and add its words", async () => {
    await page.goto("/en/dashboard");
    await page.getByRole("link", { name: "Open lesson" }).click();
    await expect(page.getByRole("heading", { name: "Greetings", exact: true })).toBeVisible();
    await page.getByRole("button", { name: "Add all words to flashcards" }).click();
    await expect(page.getByText("20 cards added")).toBeVisible();
  });
  await test.step("take the quiz and get every answer right", async () => {
    await page.getByRole("link", { name: "Take the quiz" }).click();
    await page.getByRole("button", { name: "Start", exact: true }).click();
    await expect(page.getByText("Question 1 of 12")).toBeVisible();
    const id = Number(page.url().split("/").pop());
    const key = JSON.parse(tinker(`$a = App\\Models\\TestAttempt::find(${id}); echo json_encode(array_map(fn ($r) => ($q = App\\Models\\Question::find($r['id'])) ? ['type' => $q->type, 'answer' => $q->answer, 'options' => array_column($q->options ?? [], 'zh')] : null, $a->question_set));`)) as { type: string; answer: number | string; options: string[] }[];
    for (const [i, q] of key.entries()) {
      await expect(page.getByText(`Question ${i + 1} of 12`)).toBeVisible();
      if (q.type === "choice") await page.getByRole("radio").nth(q.answer as number).check();
      else {
        let rest = (q.answer as string).replace(/[\s\p{P}]/gu, "");
        const left = [...q.options];
        while (left.length) {
          const next = left.filter((o) => rest.startsWith(o.replace(/[\s\p{P}]/gu, ""))).sort((a, b) => b.length - a.length)[0];
          await page.getByRole("main").getByRole("button", { name: next, exact: true }).last().click();
          left.splice(left.indexOf(next), 1);
          rest = rest.slice(next.replace(/[\s\p{P}]/gu, "").length);
        }
      }
      if (i < key.length - 1) await page.getByRole("button", { name: "Next", exact: true }).click();
    }
    await expect(page.getByText("12 of 12 answered")).toBeVisible();
    await page.getByRole("banner").or(page.getByRole("main")).getByRole("button", { name: "Finish test" }).first().click();
    await page.getByRole("dialog").getByRole("button", { name: "Finish test" }).click();
    await expect(page.getByText("100%").first()).toBeVisible();
    await expect(page.getByText("Passed")).toBeVisible();
  });
  await test.step("progress is saved", async () => {
    await page.goto("/en/dashboard");
    await expect(page.getByText("1 of 15 lessons done")).toBeVisible();
    await expect(page.getByRole("heading", { name: "1 days in a row" })).toBeVisible();
  });
  await test.step("review flashcards", async () => {
    await page.goto("/en/flashcards");
    for (let i = 0; i < 3; i++) {
      await page.getByRole("button", { name: "Show answer" }).click();
      await page.getByRole("button", { name: /^Easy/ }).click();
      await expect(page.getByText(`${9 - i} left in this round`)).toBeVisible();
    }
  });
  await test.step("paid content is closed", async () => {
    await page.goto("/en/lessons/L3-01");
    await expect(page.getByText("This part needs a paid plan")).toBeVisible();
  });
  await test.step("buy Premium", async () => {
    await page.goto("/en/pricing");
    await page.getByRole("button", { name: "Choose Premium" }).click();
    await page.getByLabel("Simulated payment").check();
    await page.getByRole("button", { name: /^Pay ৳199/ }).click();
    await page.getByRole("link", { name: "Pay", exact: true }).click();
    await expect(page.getByRole("heading", { name: "Payment received" })).toBeVisible();
    await page.getByRole("link", { name: "Receipt" }).click();
    await expect(page.getByText(/CMBD-\d{4}-\d{6}/)).toBeVisible();
  });
  await test.step("premium content is open", async () => {
    await page.goto("/en/lessons/L3-01");
    await expect(page.getByRole("heading", { name: /^Words \(/ })).toBeVisible();
    await page.goto("/en/exams/hsk-3-mock-1");
    await expect(page.getByRole("button", { name: "Start", exact: true })).toBeVisible();
  });
  expect(problems).toEqual([]);
});

test("reading, dictation, speaking, characters and dictionary work", async ({ page }) => {
  tinker("App\\Models\\User::where('email','student@demo.test')->first()->flashcards()->delete(); echo 1;");
  await page.goto("/en/reading/read-1-001");
  await page.getByRole("button", { name: "爸爸", exact: true }).first().click();
  await expect(page.getByRole("status").filter({ hasText: "dad" })).toBeVisible();
  await page.getByRole("main").getByText("四口", { exact: true }).click();
  await page.getByRole("button", { name: "Check", exact: true }).first().click();
  await expect(page.getByText("Correct", { exact: true }).first()).toBeVisible();

  await page.goto("/en/listening?level=1");
  await page.getByLabel("Write what you hear").fill("你好");
  await page.getByRole("button", { name: "Check", exact: true }).click();
  await expect(page.getByText(/^(Correct|Not quite)$/)).toBeVisible();

  await page.goto("/en/dictionary");
  await page.getByRole("searchbox").fill("laoshi");
  await page.getByRole("button", { name: "Search" }).click();
  await expect(page.getByText("老师").first()).toBeVisible();

  await page.goto("/en/hanzi/" + encodeURIComponent("一"));
  await page.getByRole("button", { name: "Write", exact: true }).click();
  const box = (await page.getByRole("img", { name: /Practice square/ }).boundingBox())!;
  await page.mouse.move(box.x + 35, box.y + box.height * 0.52);
  await page.mouse.down();
  await page.mouse.move(box.x + box.width - 35, box.y + box.height * 0.5, { steps: 12 });
  await page.mouse.up();
  await expect(page.getByText(/Perfect|missed strokes/)).toBeVisible();

  await page.goto("/en/login");
  await page.getByLabel("Email", { exact: true }).fill("student@demo.test");
  await page.getByLabel("Password", { exact: true }).fill("demo-pass-123");
  await page.getByRole("main").getByRole("button", { name: "Sign in" }).click();
  await page.waitForURL(/dashboard/);
  await page.goto("/en/speaking?level=1");
  await page.getByRole("button", { name: "Record my answer" }).first().click();
  await page.waitForTimeout(1500);
  await page.getByRole("button", { name: "Stop and save" }).click();
  await expect(page.getByText("Recording saved")).toBeVisible();
  await page.getByRole("button", { name: "Delete" }).first().click();
});
