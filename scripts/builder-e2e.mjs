// E2E конструктора страниц против локального Apache (http://localhost:8099) с распакованным dist-hosting.
import { chromium } from "playwright";
import assert from "node:assert/strict";
import fs from "node:fs";
const B = process.env.BASE || "http://localhost:8099";
const b = await chromium.launch({ channel: "chrome" });
const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } });
const p = await ctx.newPage();
const errs = [];
p.on("pageerror", (e) => errs.push(String(e)));
const step = (s) => console.log("✓", s);

await p.goto(B + "/admin/");
if (await p.getByLabel("Ключ настройки (от разработчика)").count()) {
  await p.getByLabel("Ключ настройки (от разработчика)").fill("e2e-setup-token-123");
  await p.getByLabel("Ваше имя").fill("Админ");
  await p.getByLabel("Email").fill("a@test.ru");
  await p.getByLabel(/Пароль/).fill("Admin2026pass");
  await p.getByRole("button", { name: "Создать администратора" }).click();
  await p.getByText("Администратор создан").waitFor();
}
await p.getByLabel("Email").fill("a@test.ru"); await p.getByLabel("Пароль").fill("Admin2026pass");
await p.getByRole("button", { name: "Войти" }).click();
await p.getByText("Панель сайта").waitFor();
await p.locator("#adminmenu").getByRole("link", { name: "Страницы", exact: true }).click();
await p.getByRole("heading", { name: /^Страницы/ }).waitFor();
assert.ok(await p.locator("tr", { hasText: "Главная" }).count(), "main pages in list");
await p.getByRole("link", { name: "Добавить новую" }).first().click();
step("login + pages list");

// slug collision with static page
await p.locator(".newpage [name=title]").fill("Тест");
await p.locator(".newpage [name=slug]").fill("arenda-avto-s-voditelem-v-alanii");
await p.getByRole("button", { name: "Создать и открыть конструктор" }).click();
await p.getByText("Такой адрес уже есть на сайте").waitFor();
step("slug collision blocked");

await p.locator(".newpage [name=title]").fill("Аренда минивэна в Стамбуле");
assert.equal(await p.locator(".newpage [name=slug]").inputValue(), "arenda-miniven-a-v-stambule".replace("miniven-a", "minivena"));
await p.locator(".newpage [name=slug]").fill("arenda-minivena");
await p.getByRole("button", { name: "Создать и открыть конструктор" }).click();
await p.waitForURL(/a=edit/);
await p.waitForFunction(() => window.vbEditor && window.vbEditor.getHtml().includes("Заголовок страницы"), null, { timeout: 30000 });
await p.locator(".gjs-block-label", { hasText: "Первый экран" }).first().waitFor();
step("editor loaded with landing template + blocks");

// edit content through the editor and add a block
await p.evaluate(() => {
  const ed = window.vbEditor;
  const h1 = ed.getWrapper().find("h1")[0];
  h1.components("Аренда минивэна с водителем");
  ed.getWrapper().append(window.VB_BLOCKS.find((b) => b.id === "prices").content);
});
await p.evaluate(() => { const ed = window.vbEditor; ed.select(ed.getWrapper().find("h1")[0]); });
await p.locator("#bx-settings").waitFor();
await p.locator(".bx-tabs button", { hasText: "Стиль" }).click();
await p.screenshot({ path: "/tmp/builder-editor.png" });
await p.locator("#bx-close").click();
await p.locator("#bx-search").fill("форм");
assert.ok(await p.locator(".gjs-block-label", { hasText: "Только форма" }).isVisible());
await p.locator("#bx-search").fill("");
await p.getByRole("button", { name: "Опубликовать" }).click();
await p.locator("#vb-status", { hasText: "Опубликовано на сайте" }).waitFor();
step("published");

const pub = await ctx.newPage();
const r = await pub.goto(B + "/arenda-minivena");
assert.equal(r.status(), 200);
const html = await pub.content();
assert.ok(html.includes("Аренда минивэна с водителем"), "edited h1 on live page");
assert.ok(html.includes("Стоимость трансфера"), "added block on live page");
assert.ok(html.includes('class="header"') && html.includes("footer"), "site header/footer");
assert.ok(html.includes("/builder/site-blocks.css"));
await pub.screenshot({ path: "/tmp/builder-live.png", fullPage: true });
await pub.setViewportSize({ width: 390, height: 844 });
await pub.screenshot({ path: "/tmp/builder-live-m.png", fullPage: false });
step("live page renders with site shell");

// form on the live page posts to /api/booking (not configured locally → error message shown)
await pub.setViewportSize({ width: 1440, height: 900 });
await pub.locator("form[data-vb-form] [name=name]").fill("Тест");
await pub.locator("form[data-vb-form] [name=contact]").fill("+79990000000");
const [resp] = await Promise.all([pub.waitForResponse((x) => x.url().includes("/api/booking")), pub.locator("form[data-vb-form] button[type=submit]").click()]);
const sent = JSON.parse(resp.request().postData());
assert.equal(sent.form, "short"); assert.equal(sent.page, "/arenda-minivena");
await pub.locator(".vb-form-msg.err, .vb-form-msg.ok").waitFor();
step("lead form posts short form");

// settings: SEO + menu + slug change creates redirect
await p.goto(B + "/admin/builder");
{ const r = p.locator("tr", { hasText: "Аренда минивэна" }); await r.hover(); await r.locator(".row-actions").getByRole("link", { name: "Свойства и SEO", exact: true }).click(); }
await p.locator("#ys-kw").fill("минивэн Стамбул");
await p.locator("#ys-title").fill("Минивэн с водителем в Стамбуле — тест");
await p.locator("#ys-desc").fill("Описание <тест> & цены");
await p.locator("#ys-seo-results li").first().waitFor();
await p.getByLabel(/Показывать в меню/).check();
await p.getByLabel("Текст пункта меню").fill("Минивэн");
await p.locator("#ys-slug").fill("miniven-stambul");
await p.getByRole("button", { name: "Сохранить" }).click();
await p.getByText("перенаправляется на новый").waitFor();
const r2 = await pub.goto(B + "/arenda-minivena");
assert.ok(pub.url().endsWith("/miniven-stambul"), "old slug redirects");
const h2 = await pub.content();
assert.ok(h2.includes("<title>Минивэн с водителем в Стамбуле — тест</title>"));
assert.ok(h2.includes('content="Описание &lt;тест&gt; &amp; цены"'));
assert.ok(/<nav class="nav">.*href="\/miniven-stambul">Минивэн<\/a><\/nav>/s.test(h2), "menu item in header");
const sm = await (await pub.goto(B + "/sitemap.xml")).text();
assert.ok(sm.includes("/miniven-stambul"));
step("settings, SEO, menu, redirect, sitemap");

// upload image via asset manager endpoint
await p.goto(B + "/admin/builder");
{ const r = p.locator("tr", { hasText: "Аренда минивэна" }); await r.hover(); await r.locator(".row-actions").getByRole("link", { name: "Изменить", exact: true }).click(); }
await p.waitForFunction(() => window.vbEditor && window.vbEditor.getHtml().includes("Аренда минивэна с водителем"));
const up = await p.evaluate(async () => {
  const c = document.createElement("canvas"); c.width = 40; c.height = 30;
  const blob = await new Promise((res) => c.toBlob(res, "image/png"));
  const fd = new FormData(); fd.append("files[]", blob, "Фото тест.png");
  const r = await fetch("/admin/builder?a=upload", { method: "POST", body: fd, headers: { "X-CSRF-Token": window.VB.csrf } });
  return r.json();
});
assert.ok(up.data && /^\/uploads\/\d{8}-foto-test-[a-f0-9]{6}\.png$/.test(up.data[0]), JSON.stringify(up));
assert.equal((await pub.goto(B + up.data[0])).status(), 200);
const bad = await p.evaluate(async () => {
  const fd = new FormData(); fd.append("files[]", new Blob(["<?php echo 1;"], { type: "image/png" }), "x.php");
  const r = await fetch("/admin/builder?a=upload", { method: "POST", body: fd, headers: { "X-CSRF-Token": window.VB.csrf } });
  return r.status;
});
assert.equal(bad, 400);
step("image upload ok, fake image rejected");

// draft edits don't leak until publish; preview shows them
await p.evaluate(() => { window.vbEditor.getWrapper().find("h1")[0].components("Черновой заголовок"); });
await p.getByRole("button", { name: "Сохранить", exact: true }).click();
await p.locator("#vb-status", { hasText: "Сохранено" }).waitFor();
assert.ok(!(await (await pub.goto(B + "/miniven-stambul")).text()).includes("Черновой заголовок"));
const id = await p.evaluate(() => window.VB.id);
const pv = await (await p.request.get(B + "/admin/builder?a=preview&id=" + id)).text();
assert.ok(pv.includes("Черновой заголовок") && pv.includes("noindex"));
step("draft isolated, preview works");

// save as my block
await p.evaluate(() => { const ed = window.vbEditor; ed.select(ed.getWrapper().find(".vb-faq")[0]); });
p.once("dialog", (d) => d.accept("FAQ трансфер"));
await p.evaluate(() => window.vbEditor.runCommand("vb-save-block"));
await p.waitForFunction(() => window.vbEditor.BlockManager.getAll().some((b) => b.get("label") === "FAQ трансфер"));
step("save as my block");

// history restore + duplicate + unpublish
await p.locator('a[title="История версий"]').click();
await p.getByRole("heading", { name: /История/ }).waitFor();
assert.ok((await p.locator("table tr").count()) > 2);
await p.goto(B + "/admin/builder");
{ const r = p.locator("tr", { hasText: "Аренда минивэна" }).first(); await r.hover(); await r.locator(".row-actions").getByRole("button", { name: "Копировать", exact: true }).click(); }
await p.getByText("Создана копия").waitFor();
p.once("dialog", (d) => d.accept());
{ const r = p.locator("tr", { hasText: "Аренда минивэна в Стамбуле" }).filter({ hasNotText: "(копия)" }); await r.hover(); await r.locator(".row-actions").getByRole("button", { name: "Снять с публикации", exact: true }).click(); }
await p.getByText("снята с публикации").waitFor();
assert.equal((await pub.goto(B + "/miniven-stambul")).status(), 404);
step("history, duplicate, unpublish → 404");

// main site pages: listed, editable in the builder, override and revert
await p.goto(B + "/admin/builder");
await p.getByRole("heading", { name: /^Страницы/ }).waitFor();
assert.ok(await p.locator("tr", { hasText: "Главная" }).count());
const alRow = p.locator("tr", { hasText: "/arenda-avto-s-voditelem-v-alanii" });
await alRow.hover(); await alRow.locator(".row-actions").getByRole("button", { name: "Изменить в конструкторе" }).click();
await p.waitForURL(/a=edit/);
await p.waitForFunction(() => window.vbEditor && window.vbEditor.getWrapper().find("form[data-vb-form]").length === 1, null, { timeout: 30000 });
const origH1 = await p.evaluate(() => window.vbEditor.getWrapper().find("h1")[0].getInnerHTML());
await p.evaluate(() => { window.vbEditor.getWrapper().find("h1")[0].components("Аланья — новый заголовок из конструктора"); });
await p.getByRole("button", { name: "Опубликовать" }).click();
await p.locator("#vb-status", { hasText: "Опубликовано на сайте" }).waitFor();
let al = await (await pub.goto(B + "/arenda-avto-s-voditelem-v-alanii")).text();
assert.ok(al.includes("Аланья — новый заголовок из конструктора"), "override is live");
assert.ok(al.includes('data-vb-form="full"'));
await pub.locator("form[data-vb-form] [name=name]").fill("Тест");
await pub.locator("form[data-vb-form] [name=contact]").fill("+79990000000");
await pub.locator("form[data-vb-form] [name=from]").fill("IST");
await pub.locator("form[data-vb-form] [name=to]").fill("Alanya");
await pub.locator("form[data-vb-form] [name=date]").fill("2027-01-10");
const [r3] = await Promise.all([pub.waitForResponse((x) => x.url().includes("/api/booking")), pub.locator("form[data-vb-form] button").click()]);
assert.equal(JSON.parse(r3.request().postData()).form, "full");
const smm = await (await pub.goto(B + "/sitemap.xml")).text();
assert.equal(smm.split("arenda-avto-s-voditelem-v-alanii").length - 1, 1, "no duplicate in sitemap");
await p.goto(B + "/admin/builder");
p.once("dialog", (d) => d.accept());
{ const r = p.locator("tr", { hasText: "/arenda-avto-s-voditelem-v-alanii" }); await r.hover(); await r.locator(".row-actions").getByRole("button", { name: "Вернуть прежнюю", exact: true }).click(); }
await p.getByText("снова прежняя страница").waitFor();
al = await (await pub.goto(B + "/arenda-avto-s-voditelem-v-alanii")).text();
assert.ok(!al.includes("новый заголовок из конструктора") && al.includes(origH1.slice(0, 20)), "original restored");
step("main pages: import, override live, full form, revert");

for (const [u, h] of [["/admin/builder?a=media", "Медиатека"], ["/admin/builder?a=menus", "Меню"], ["/admin/builder?a=blocks", "Мои блоки"], ["/admin/", "Панель сайта"]]) {
  await p.goto(B + u); await p.getByRole("heading", { name: new RegExp("^" + h) }).waitFor();
  if (u.includes("media")) assert.ok(await p.locator(".media-item").count() >= 1, "uploaded image in media library");
}
await p.goto(B + "/admin/builder"); await p.screenshot({ path: "/tmp/wp-pages.png" });
step("media, menus, blocks, dashboard");

// security: anonymous can't reach builder API, _data is closed
const anon = await b.newContext();
const ap = await anon.newPage();
const ar = await ap.request.post(B + "/admin/builder?a=save", { data: { id } });
assert.equal(ar.status(), 401);
assert.equal((await ap.goto(B + "/_data/builder/pages/" + id + ".json")).status(), 403);
step("anonymous blocked, _data closed");

// existing admin + static pages still fine
assert.equal((await pub.goto(B + "/")).status(), 200);
assert.equal((await pub.goto(B + "/arenda-avto-s-voditelem-v-alanii")).status(), 200);
assert.deepEqual(errs, [], "page errors: " + errs.join("\n"));
step("static pages ok, no JS errors");
await b.close();
console.log("ALL OK");
