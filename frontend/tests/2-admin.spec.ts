import { expect, test } from "@playwright/test";
import { signIn, tinker, totp } from "./helpers";

test("an administrator manages content, people, payments and reports", async ({ page }) => {
  tinker("$u=App\\Models\\User::where('email','admin@demo.test')->first(); $u->forceFill(['two_factor_secret'=>null,'two_factor_confirmed_at'=>null,'two_factor_last_step'=>null])->save(); foreach (['孟加拉国','测试词'] as $w) App\\Models\\Word::where('simplified',$w)->delete(); App\\Models\\Curriculum::where('code','test-cur')->delete(); echo 1;");
  page.on("dialog", (d) => d.accept());

  await test.step("two-step sign-in is required", async () => {
    await signIn(page, "admin@demo.test");
    await page.waitForURL(/dashboard/);
    await page.goto("/en/admin");
    await expect(page.getByRole("heading", { name: "Protect this account first" })).toBeVisible();
    await page.getByLabel("Current password").fill("demo-pass-123");
    await page.getByRole("button", { name: "Turn on" }).click();
    const secret = await page.locator("code").innerText();
    await page.getByLabel("Code", { exact: true }).fill(totp(secret));
    await page.getByRole("button", { name: "Confirm" }).click();
    await expect(page.getByText("Keep these recovery codes somewhere safe.")).toBeVisible();
    await page.getByRole("button", { name: "I have saved them" }).click();
    await page.getByRole("button", { name: "Open the admin area" }).click();
    await expect(page.getByRole("heading", { name: "Overview" })).toBeVisible();
    await page.getByRole("banner").getByRole("button", { name: "Sign out" }).click();
    await signIn(page, "admin@demo.test");
    await page.getByLabel("Code", { exact: true }).fill(totp(secret, 1));
    await page.getByRole("main").getByRole("button", { name: "Sign in" }).click();
    await page.waitForURL(/dashboard/);
  });
  await test.step("create a curriculum", async () => {
    await page.goto("/en/admin/curricula/new");
    await page.getByLabel("Code *").fill("test-cur");
    await page.getByLabel("Name *").fill("Test curriculum");
    await page.getByLabel("Standard *").selectOption("HSK2.0");
    await page.getByLabel("Edition *").fill("2010");
    await page.getByRole("button", { name: "Save" }).click();
    await expect(page).toHaveURL(/curricula\/\d+$/);
  });
  await test.step("add a word with translations and an example", async () => {
    await page.goto("/en/admin/words/new");
    await page.getByLabel("Code *").first().fill(`V-T${Date.now()}`);
    await page.getByLabel("Curriculum *").selectOption({ label: "HSK 3.0" });
    await page.getByLabel("Level *").selectOption({ label: "HSK 1" });
    await page.getByLabel("Syllabus number *").fill("9001");
    await page.getByLabel("Simplified *").fill("孟加拉国");
    await page.getByLabel("Pinyin *").first().fill("Mèngjiālāguó");
    const meaning = page.getByRole("group", { name: "Meaning" });
    await meaning.getByLabel("English").fill("Bangladesh");
    await meaning.getByLabel("Bengali").fill("বাংলাদেশ");
    await page.getByRole("button", { name: "Add row" }).first().click();
    await page.getByRole("textbox", { name: "Chinese *", exact: true }).fill("我是孟加拉国人。");
    await page.getByLabel("Pinyin *").last().fill("Wǒ shì Mèngjiālāguórén.");
    await page.getByLabel("Bengali *").fill("আমি বাংলাদেশি।");
    await page.getByRole("button", { name: "Save" }).click();
    await expect(page).toHaveURL(/words\/\d+$/);
    for (const step of ["Send to review", "Approve", "Publish"]) await page.getByRole("button", { name: step, exact: true }).click();
    await expect(page.locator("aside").getByText("Published", { exact: true }).first()).toBeVisible();
    const id = page.url().split("/").pop();
    await page.goto(`/en/vocabulary/${id}`);
    await expect(page.getByText("我是孟加拉国人。")).toBeVisible();
    await expect(page.getByText("Reviewed", { exact: true })).toBeVisible();
  });
  await test.step("publish a lesson", async () => {
    const code = `T-${Date.now()}`;
    await page.goto("/en/admin/lessons/new");
    await page.getByLabel("Code *").first().fill(code);
    await page.getByLabel("Course *").selectOption({ label: "hsk-1" });
    await page.getByLabel("Order *").fill("99");
    await page.getByRole("group", { name: "Title" }).getByLabel("English").fill("Extra lesson");
    await page.getByRole("button", { name: "Add row" }).click();
    await page.getByLabel("Code *").last().fill("V-0147");
    await page.getByRole("button", { name: "Save" }).click();
    await expect(page).toHaveURL(/lessons\/\d+$/);
    for (const step of ["Send to review", "Approve", "Publish"]) await page.getByRole("button", { name: step, exact: true }).click();
    await expect(page.locator("aside").getByText("Published", { exact: true }).first()).toBeVisible();
    await page.goto(`/en/lessons/${code}`);
    await expect(page.getByRole("heading", { name: "Extra lesson" })).toBeVisible();
    tinker(`App\\Models\\Lesson::where('code','${code}')->delete(); echo 1;`);
  });
  await test.step("import a file and undo it", async () => {
    await page.goto("/en/admin/import");
    await page.getByLabel("File (.xlsx or .csv)").setInputFiles({ name: "w.csv", mimeType: "text/csv", buffer: Buffer.from("level,simplified,pinyin,meaning_bn,meaning_en\n1,测试词,cèshìcí,পরীক্ষার শব্দ,test word\n1,,x,ক,k\n") });
    await page.getByRole("button", { name: "Check file" }).click();
    await expect(page.getByText("2 rows: 1 good, 0 already here, 1 with problems")).toBeVisible();
    await page.getByRole("button", { name: "Import", exact: true }).click();
    await expect(page.getByText("1 added, 0 updated", { exact: true })).toBeVisible();
    await page.getByRole("button", { name: "Undo" }).first().click();
    await expect(page.getByText("Import undone")).toBeVisible();
  });
  await test.step("manage a user", async () => {
    await page.goto("/en/admin/users?q=student@demo.test");
    await page.getByRole("button", { name: "Open" }).click();
    await page.getByLabel("Reason").fill("Teacher sample");
    await page.getByRole("dialog").getByRole("button", { name: "Give a plan" }).click();
    await expect(page.getByRole("dialog").getByText(/Premium: Active/).first()).toBeVisible();
  });
  await test.step("payments, reports, settings and logs", async () => {
    await page.goto("/en/admin/payments");
    await expect(page.getByRole("table", { name: "Payments" })).toBeVisible();
    await page.getByRole("button", { name: "Refund" }).first().click();
    await page.getByLabel("Reason").fill("Test refund");
    await page.getByRole("dialog").getByRole("button", { name: "Refund" }).click();
    await expect(page.getByText("Refunded", { exact: true }).last()).toBeVisible();
    await page.goto("/en/admin/reports");
    await expect(page.getByRole("heading", { name: "Income by month, before refunds" })).toBeVisible();
    await page.goto("/en/admin/logs");
    await expect(page.getByText("payment.refunded").first()).toBeVisible();
    await page.goto("/en/admin/settings");
    await expect(page.getByLabel("Show the beta notice")).toBeChecked();
  });
});
