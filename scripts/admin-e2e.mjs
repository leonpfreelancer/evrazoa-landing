import { chromium } from "playwright";
import assert from "node:assert/strict";
const B = "http://localhost:8099";
const b = await chromium.launch({ channel: "chrome" });
const ctx = await b.newContext();
const p = await ctx.newPage();
const errs = [];
const step = (s) => console.log("✓", s);
await p.goto(B + "/admin/");
await p.getByLabel("Ключ настройки (от разработчика)").fill("e2e-setup-token-123");
await p.getByLabel("Ваше имя").fill("Маркетолог");
await p.getByLabel("Email").fill("m@test.ru");
await p.getByLabel(/Пароль/).fill("Marketing2026");
await p.getByRole("button", { name: "Создать администратора" }).click();
await p.getByText("Администратор создан").waitFor();
// wrong password → error
await p.getByLabel("Email").fill("m@test.ru"); await p.getByLabel("Пароль").fill("wrongpass1"); await p.getByRole("button", { name: "Войти" }).click();
await p.getByText("Неверный email или пароль").waitFor();
await p.getByLabel("Email").fill("m@test.ru"); await p.getByLabel("Пароль").fill("Marketing2026"); await p.getByRole("button", { name: "Войти" }).click();
await p.getByText("Панель сайта").waitFor();
step("setup + login");

await p.locator("#adminmenu").getByRole("link", { name: "Настройки", exact: true }).click();
await p.getByLabel("Яндекс Метрика — номер счётчика").fill("98765432");
await p.getByLabel("Google Tag Manager — ID контейнера").fill("gtm-abc1234");
await p.getByLabel(/Яндекс Вебмастер/).fill("abc123def");
await p.getByRole("button", { name: "Сохранить" }).click();
await p.getByText("Счётчики уже на сайте").waitFor();
step("counters");

await p.locator("#adminmenu").getByRole("link", { name: "SEO", exact: true }).click();
await p.locator("td.title a").first().click();
await p.locator("#ys-kw").fill("трансфер Стамбул");
await p.locator("#ys-title").fill('Трансфер Стамбул "VIP" & аэропорт %%sep%% %%sitename%%');
await p.locator("#ys-desc").fill("Новое описание для теста <b>");
await p.locator("#ys-seo-results li").first().waitFor();
assert.ok(await p.locator("#ys-sn-title").textContent().then(t => t.includes("— Евразия Сити Транс")), "snippet vars");
assert.ok(await p.locator("#ys-read-results li").count() > 0, "readability results");
await p.locator('.ys-tabs button[data-tab="social"]').click();
await p.locator("#ys-og-title").fill("OG заголовок тест");
await p.getByRole("button", { name: "Сохранить" }).click();
await p.getByText("Изменения уже на сайте").waitFor();
step("seo saved");

await p.locator("#adminmenu").getByRole("link", { name: "Настройки", exact: true }).click(); await p.locator("#adminmenu").getByRole("link", { name: "Редиректы", exact: true }).click();
await p.locator('input[name="from[]"]').last().fill("/old-promo");
await p.locator('input[name="to[]"]').last().fill("/arenda-avto-s-voditelem-v-antalye");
await p.getByRole("button", { name: "Сохранить" }).click();
await p.getByText("Сохранено.").waitFor();
step("redirect saved");

// Check public page after hydration
const site = await ctx.newPage();
site.on("pageerror", (e) => errs.push(e.message));
site.on("console", (m) => { if (m.type() === "error" && /hydrat/i.test(m.text())) errs.push(m.text()); });
await site.route(/mc\.yandex\.ru|googletagmanager|app\.visualtrack\.app/, (r) => r.abort());
await site.goto(B + "/");
await site.waitForTimeout(2500);
assert.equal(await site.title(), 'Трансфер Стамбул "VIP" & аэропорт — Евразия Сити Транс', "title survives hydration");
assert.equal(await site.locator('meta[name="description"]').getAttribute("content"), "Новое описание для теста <b>");
assert.equal(await site.locator('meta[property="og:title"]').getAttribute("content"), "OG заголовок тест");
assert.equal(await site.locator('meta[name="yandex-verification"]').getAttribute("content"), "abc123def");
const html = await (await fetch(B + "/")).text();
assert.ok(html.includes('ym(98765432,"init"') && html.includes("GTM-ABC1234"), "counters injected");
assert.ok((await (await fetch(B + "/arenda-avto-s-voditelem-v-antalye")).text()).includes("98765432"), "counters on all pages");
step("public page: title/meta survive hydration, counters on all pages");
const r = await fetch(B + "/old-promo?utm_source=x", { redirect: "manual" });
assert.equal(r.status, 301); assert.equal(r.headers.get("location"), "/arenda-avto-s-voditelem-v-antalye?utm_source=x");
step("redirect 301 keeps utm");

await p.locator("#adminmenu").getByRole("link", { name: "Инструменты", exact: true }).click();
p.once("dialog", (d) => d.accept());
await p.getByRole("button", { name: "Восстановить" }).first().click();
await p.getByText("Версия восстановлена").waitFor();
step("history restore");
assert.deepEqual(errs, [], "no hydration errors");
console.log("ALL OK");
await b.close();
