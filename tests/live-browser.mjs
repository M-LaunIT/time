// Read-only production check. Does not read the setup key, register or log in.
import assert from "node:assert/strict";
import fs from "node:fs/promises";
import { existsSync } from "node:fs";
import path from "node:path";
import { pathToFileURL, fileURLToPath } from "node:url";
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const { chromium } = await import(process.env.TIME_PLAYWRIGHT ? pathToFileURL(process.env.TIME_PLAYWRIGHT).href : "playwright");
const base = process.argv[2] || process.env.TIME_APP_URL;
assert(base?.startsWith("https://"), "Aufruf: node tests/live-browser.mjs https://zeit.example.org");
const options = { headless: true };
if (existsSync("C:/Program Files/Google/Chrome/Application/chrome.exe")) options.channel = "chrome";
else if (existsSync("C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe")) options.channel = "msedge";
const browser = await chromium.launch(options);
try {
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
  const errors = [];
  page.on("pageerror", error => errors.push(error.message));
  page.on("console", message => { if (message.type() === "error") errors.push(message.text()); });
  await page.goto(base, { waitUntil: "networkidle" });
  await page.locator("#auth-view").waitFor({ state: "visible" });
  assert(await page.locator("#setup-form").isVisible() || await page.locator("#login-form").isVisible());
  assert.deepEqual(errors, [], "No production browser/CSP errors");
  await fs.mkdir(path.join(root, ".local/screenshots"), { recursive: true });
  await page.screenshot({ path: path.join(root, ".local/screenshots/live-einrichtung.png"), fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
  await page.screenshot({ path: path.join(root, ".local/screenshots/live-handy.png"), fullPage: true });
  console.log("PASS: live HTTPS app initializes in browser, login/setup visible, no JavaScript/CSP errors, mobile layout fits.");
} finally {
  await browser.close();
}
