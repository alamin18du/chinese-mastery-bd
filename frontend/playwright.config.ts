import { defineConfig } from "@playwright/test";

/** Needs the API on :8000 (APP_ENV=local, SANDBOX_GATEWAY=true, MAIL_MAILER=log) and the website on :3000. See docs/TESTING.md. */
export default defineConfig({
  testDir: "tests",
  timeout: 90_000,
  workers: 1,
  retries: 0,
  reporter: [["list"]],
  use: {
    baseURL: process.env.BASE_URL ?? "http://localhost:3000",
    screenshot: "only-on-failure",
    permissions: ["microphone"],
    launchOptions: { executablePath: process.env.CHROME || undefined, args: ["--use-fake-ui-for-media-stream", "--use-fake-device-for-media-stream"] },
  },
});
