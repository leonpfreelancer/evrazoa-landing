// SEO-анализ в стиле Yoast SEO для русского текста: сниппет, проверки SEO и читаемости, превью для соцсетей.
(function () {
  var Y = window.YOAST || {};
  var $ = function (id) { return document.getElementById(id); };
  var SEP = "—";
  var TR = { "а": "a", "б": "b", "в": "v", "г": "g", "д": "d", "е": "e", "ё": "e", "ж": "zh", "з": "z", "и": "i", "й": "y", "к": "k", "л": "l", "м": "m", "н": "n", "о": "o", "п": "p", "р": "r", "с": "s", "т": "t", "у": "u", "ф": "f", "х": "kh", "ц": "ts", "ч": "ch", "ш": "sh", "щ": "shch", "ъ": "", "ы": "y", "ь": "", "э": "e", "ю": "yu", "я": "ya" };
  var STOP = ["и", "в", "во", "на", "с", "со", "по", "к", "ко", "у", "о", "об", "от", "до", "из", "за", "для", "при", "а", "но", "или", "не", "что", "как", "the", "a", "of", "in", "to"];
  var TRANSITION = ["однако", "поэтому", "кроме того", "например", "во-первых", "во-вторых", "таким образом", "итак", "также", "потому что", "в результате", "следовательно", "впрочем", "тем не менее", "в итоге", "наконец", "к тому же", "в то же время", "между тем", "иначе говоря", "то есть", "в частности", "прежде всего", "затем", "после этого", "сначала", "кстати", "значит", "в общем", "вместе с тем", "благодаря этому", "так как", "поскольку", "несмотря на"];

  var translit = function (s) { return String(s).toLowerCase().split("").map(function (c) { return TR[c] !== undefined ? TR[c] : c; }).join("").replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, ""); };
  var words = function (s) { return (String(s).toLowerCase().match(/[a-zа-яё0-9]+(?:-[a-zа-яё0-9]+)*/gi) || []); };
  // Простое приведение слов к основе, чтобы «Стамбул», «Стамбуле», «Стамбула» считались одним словом.
  var stem = function (w) { w = w.toLowerCase().replace(/ё/g, "е"); return w.length > 5 ? w.slice(0, w.length - 2) : w.length > 3 ? w.slice(0, w.length - 1) : w; };
  var kwStems = function (kw) { return words(kw).filter(function (w) { return STOP.indexOf(w) === -1; }).map(stem); };
  var hasAll = function (text, stems) {
    if (!stems.length) return false;
    var ws = words(text).map(stem);
    return stems.every(function (s) { return ws.some(function (w) { return w.indexOf(s) === 0 || s.indexOf(w) === 0 && w.length >= 3; }); });
  };
  var vars = function (s) { return String(s || "").split("%%title%%").join(Y.pageTitle || "").split("%%sitename%%").join(Y.siteName || "").split("%%sep%%").join(SEP).split("%%page%%").join("").replace(/\s+/g, " ").trim(); };

  // Ширина текста в пикселях, как у заголовка Google (Arial 20px).
  var canvas = document.createElement("canvas").getContext("2d");
  var px = function (s, font) { canvas.font = font || "20px Arial"; return canvas.measureText(s).width; };

  // Разбор содержимого страницы
  var doc = new DOMParser().parseFromString("<div id='r'>" + (Y.content || "") + "</div>", "text/html");
  var root = doc.getElementById("r");
  root.querySelectorAll("script,style,noscript,svg").forEach(function (n) { n.remove(); });
  var bodyText = (root.textContent || "").replace(/\s+/g, " ").trim();
  var paragraphs = Array.prototype.map.call(root.querySelectorAll("p,li,blockquote,summary,dd"), function (p) { return p.textContent.replace(/\s+/g, " ").trim(); }).filter(function (t) { return words(t).length > 2; });
  if (!paragraphs.length && bodyText) paragraphs = [bodyText];
  var h1s = root.querySelectorAll("h1");
  var subheads = Array.prototype.map.call(root.querySelectorAll("h2,h3"), function (h) { return h.textContent.trim(); });
  var imgs = root.querySelectorAll("img");
  var links = Array.prototype.map.call(root.querySelectorAll("a[href]"), function (a) { return a.getAttribute("href"); });
  var host = (Y.urlBase || "").replace(/^https?:\/\//, "").replace(/\/.*$/, "");
  var internal = links.filter(function (h) { return /^(\/(?!\/)|#)/.test(h) || h.indexOf(host) !== -1; });
  var outbound = links.filter(function (h) { return /^https?:\/\//.test(h) && h.indexOf(host) === -1 && !/wa\.me|t\.me|tel:|mailto:/.test(h); });
  // Предложения ищем внутри каждого блока (абзац, заголовок, пункт списка, кнопка) — блок без точки тоже предложение.
  var blocks = [];
  root.querySelectorAll("p,li,h1,h2,h3,h4,h5,h6,blockquote,summary,dd,dt,td,th,figcaption,a,button,label").forEach(function (el) {
    if (el.querySelector("p,li,h1,h2,h3,h4,h5,h6,blockquote,summary,dd,dt,td,th,figcaption")) return;
    if (el.closest("a,button") && el.closest("a,button") !== el) return;
    if ((el.tagName === "A" || el.tagName === "BUTTON") && el.closest("p,li,h1,h2,h3,h4,h5,h6,td,dd,summary,label")) return;
    var t = el.textContent.replace(/\s+/g, " ").trim(); if (t) blocks.push(t);
  });
  if (!blocks.length && bodyText) blocks = [bodyText];
  var sentences = [];
  blocks.forEach(function (b) { b.split(/(?<=[.!?…])\s+(?=[А-ЯЁA-Z0-9«"])/).forEach(function (x) { if (words(x).length) sentences.push(x.trim()); }); });

  function result(score, title, text) { return { score: score, title: title, text: text }; }
  function overall(list) {
    var bad = list.filter(function (r) { return r.score === "bad"; }).length;
    var ok = list.filter(function (r) { return r.score === "ok"; }).length;
    var good = list.filter(function (r) { return r.score === "good"; }).length;
    var total = bad * 3 + ok * 6 + good * 9;
    var pct = list.length ? total / (list.length * 9) : 0;
    if (!list.length) return "na";
    var sc = pct >= 0.7 ? "good" : pct >= 0.4 ? "ok" : "bad";
    return sc === "good" && bad > 0 ? "ok" : sc;
  }

  function seoChecks(v) {
    var out = [];
    var kw = v.kw.trim();
    var st = kwStems(kw);
    var title = vars(v.title || Y.defaults.title || "%%title%% %%sep%% %%sitename%%");
    var desc = vars(v.desc || Y.defaults.description || "");
    var wc = words(bodyText).length;
    if (!kw) out.push(result("bad", "Ключевая фраза", "Не задана ключевая фраза. Укажите, по какому запросу эта страница должна находиться в поиске."));
    else {
      var ti = hasAll(title, st);
      var atStart = ti && st.length && stem(words(title)[0] || "").indexOf(st[0]) === 0;
      out.push(ti ? result(atStart ? "good" : "ok", "Ключевая фраза в SEO-заголовке", atStart ? "Ключевая фраза стоит в начале заголовка. Отлично!" : "Ключевая фраза есть в заголовке, но не в начале. Перенесите её ближе к началу.")
        : result("bad", "Ключевая фраза в SEO-заголовке", "В SEO-заголовке нет ключевой фразы. Добавьте её."));
      out.push(hasAll(desc, st) ? result("good", "Ключевая фраза в мета-описании", "Ключевая фраза есть в мета-описании. Хорошо!") : result("bad", "Ключевая фраза в мета-описании", desc ? "В мета-описании нет ключевой фразы. Добавьте её." : "Мета-описание не задано — поисковик возьмёт случайный кусок текста."));
      var slugT = (v.slug || "").replace(/-/g, " ");
      var kwT = st.map(function (s) { return translit(s); });
      var inSlug = v.slug === "index" || kwT.every(function (s) { return slugT.indexOf(s.slice(0, Math.max(3, s.length - 1))) !== -1; });
      out.push(inSlug ? result("good", "Ключевая фраза в адресе", v.slug === "index" ? "Это главная страница — адрес не важен." : "Ключевая фраза есть в адресе страницы.") : result("ok", "Ключевая фраза в адресе", "В адресе страницы нет ключевой фразы (транслитом). Например: " + translit(kw)));
      var intro = paragraphs[0] || "";
      out.push(hasAll(intro, st) ? result("good", "Ключевая фраза во вступлении", "Ключевая фраза есть в первом абзаце.") : result("bad", "Ключевая фраза во вступлении", "В первом абзаце нет ключевой фразы. Упомяните её в начале текста."));
      var ws = words(bodyText).map(stem);
      var hits = 0;
      for (var i = 0; i < ws.length; i++) if (ws[i].indexOf(st[0]) === 0 && st.every(function (s, j) { return (ws[i + j] || "").indexOf(s) === 0; })) hits++;
      var dens = wc ? hits * st.length / wc * 100 : 0;
      out.push(hits === 0 ? result("bad", "Плотность ключевой фразы", "Ключевая фраза в тексте не встречается (точным порядком слов). Используйте её хотя бы 2–3 раза.")
        : dens < 0.5 ? result("ok", "Плотность ключевой фразы", "Ключевая фраза встречается " + hits + " раз(а) — " + dens.toFixed(1) + "%. Используйте её чаще.")
        : dens > 3 ? result("bad", "Плотность ключевой фразы", "Ключевая фраза встречается слишком часто: " + dens.toFixed(1) + "%. Это похоже на переспам.")
        : result("good", "Плотность ключевой фразы", "Ключевая фраза встречается " + hits + " раз(а) — " + dens.toFixed(1) + "%. Отлично!"));
      var inSub = subheads.filter(function (h) { return hasAll(h, st); }).length;
      out.push(!subheads.length ? result("ok", "Ключевая фраза в подзаголовках", "На странице нет подзаголовков H2/H3.") : inSub ? result("good", "Ключевая фраза в подзаголовках", "Ключевая фраза есть в " + inSub + " из " + subheads.length + " подзаголовков.") : result("ok", "Ключевая фраза в подзаголовках", "Ни в одном подзаголовке H2/H3 нет ключевой фразы."));
      var altKw = Array.prototype.some.call(imgs, function (im) { return hasAll(im.getAttribute("alt") || "", st); });
      out.push(!imgs.length ? result("ok", "Изображения", "На странице нет изображений. Добавьте хотя бы одно.") : altKw ? result("good", "Ключевая фраза в изображениях", "Ключевая фраза есть в описании (alt) изображения.") : result("ok", "Ключевая фраза в изображениях", "Ни у одного изображения в описании (alt) нет ключевой фразы."));
      var dup = (Y.otherKws || []).some(function (o) { return o && o.trim().toLowerCase() === kw.toLowerCase(); });
      out.push(dup ? result("bad", "Ключевая фраза уже использована", "Эта ключевая фраза уже задана для другой страницы сайта. Страницы будут конкурировать в поиске.") : result("good", "Уникальная ключевая фраза", "Эта ключевая фраза не используется на других страницах."));
      var kwLen = words(kw).length;
      out.push(kwLen > 4 ? result("ok", "Длина ключевой фразы", "Ключевая фраза длинная (" + kwLen + " слов). Обычно хватает 2–4 слов.") : result("good", "Длина ключевой фразы", "Хорошая длина ключевой фразы."));
    }
    var tw = px(title);
    out.push(!title ? result("bad", "Ширина SEO-заголовка", "SEO-заголовок пуст.") : tw > 600 ? result("bad", "Ширина SEO-заголовка", "SEO-заголовок слишком длинный — Google обрежет его. Сократите до ~60 символов.") : tw < 330 ? result("ok", "Ширина SEO-заголовка", "SEO-заголовок короткий. Используйте место полностью — до ~60 символов.") : result("good", "Ширина SEO-заголовка", "Хорошая длина SEO-заголовка."));
    var dl = desc.length;
    out.push(!dl ? result("bad", "Длина мета-описания", "Мета-описание не задано.") : dl < 120 ? result("ok", "Длина мета-описания", "Мета-описание короткое (" + dl + " симв.). Используйте до 156 символов.") : dl > 156 ? result("ok", "Длина мета-описания", "Мета-описание длиннее 156 символов (" + dl + ") — его обрежут.") : result("good", "Длина мета-описания", "Хорошая длина мета-описания."));
    out.push(wc < 200 ? result("bad", "Объём текста", "В тексте " + wc + " слов — это мало. Рекомендуется минимум 300.") : wc < 300 ? result("ok", "Объём текста", "В тексте " + wc + " слов. Рекомендуется минимум 300.") : result("good", "Объём текста", "В тексте " + wc + " слов. Хорошо!"));
    out.push(h1s.length === 1 ? result("good", "Заголовок H1", "На странице один заголовок H1. Хорошо!") : h1s.length === 0 ? result("bad", "Заголовок H1", "На странице нет заголовка H1.") : result("bad", "Заголовок H1", "На странице " + h1s.length + " заголовка H1 — должен быть один."));
    out.push(internal.length ? result("good", "Внутренние ссылки", "На странице есть ссылки на другие страницы сайта (" + internal.length + ").") : result("ok", "Внутренние ссылки", "Нет ссылок на другие страницы сайта. Добавьте их."));
    out.push(outbound.length ? result("good", "Исходящие ссылки", "На странице есть ссылки на другие сайты (" + outbound.length + ").") : result("ok", "Исходящие ссылки", "Нет ссылок на другие сайты. Ссылка на полезный источник может помочь."));
    return out;
  }

  function readChecks() {
    var out = [];
    var wc = words(bodyText).length;
    if (wc < 50) return [result("ok", "Мало текста", "На странице слишком мало текста для анализа читаемости.")];
    var long = sentences.filter(function (s) { return words(s).length > 20; }).length;
    var pl = sentences.length ? long / sentences.length * 100 : 0;
    out.push(pl > 25 ? result(pl > 35 ? "bad" : "ok", "Длина предложений", Math.round(pl) + "% предложений длиннее 20 слов. Должно быть не больше 25%. Разбейте длинные предложения.") : result("good", "Длина предложений", "Предложения короткие и понятные."));
    var longP = paragraphs.filter(function (p) { return words(p).length > 150; }).length;
    out.push(longP ? result(longP > 1 ? "bad" : "ok", "Длина абзацев", longP + " абзац(а) длиннее 150 слов. Разбейте их.") : result("good", "Длина абзацев", "Абзацы нормальной длины."));
    var parts = (root.innerHTML || "").split(/<h[23][^>]*>/i).map(function (x) { return words(x.replace(/<[^>]+>/g, " ")).length; });
    var bigPart = parts.some(function (n) { return n > 300; });
    out.push(wc > 300 && !subheads.length ? result("bad", "Подзаголовки", "Текст длиннее 300 слов, но без подзаголовков. Разбейте его подзаголовками H2/H3.") : bigPart ? result("ok", "Распределение подзаголовков", "Есть участок текста длиннее 300 слов без подзаголовка.") : result("good", "Распределение подзаголовков", "Подзаголовки распределены хорошо."));
    var tr = sentences.filter(function (s) { var l = s.toLowerCase(); return TRANSITION.some(function (t) { return l.indexOf(t) !== -1; }); }).length;
    var tp = sentences.length ? tr / sentences.length * 100 : 0;
    out.push(tp < 20 ? result(tp < 10 ? "bad" : "ok", "Связующие слова", "Только " + Math.round(tp) + "% предложений содержат связующие слова («поэтому», «например», «кроме того»). Добавьте их — текст станет связнее.") : result("good", "Связующие слова", "Связующих слов достаточно (" + Math.round(tp) + "%)."));
    var firsts = sentences.map(function (s) { return (words(s)[0] || ""); });
    var rep = 0;
    for (var i = 2; i < firsts.length; i++) if (firsts[i] && firsts[i] === firsts[i - 1] && firsts[i] === firsts[i - 2]) rep++;
    out.push(rep ? result("ok", "Одинаковое начало предложений", "Несколько предложений подряд начинаются с одного слова. Разнообразьте начало.") : result("good", "Одинаковое начало предложений", "Предложения начинаются по-разному."));
    var syl = (bodyText.toLowerCase().match(/[аеёиоуыэюяaeiouy]/g) || []).length;
    var fre = sentences.length && wc ? 206.835 - 1.52 * (wc / sentences.length) - 65.14 * (syl / wc) : 0;
    out.push(fre >= 60 ? result("good", "Удобочитаемость (Флеш–Оборнева)", "Индекс " + Math.round(fre) + " — текст лёгкий для чтения.") : fre >= 40 ? result("ok", "Удобочитаемость (Флеш–Оборнева)", "Индекс " + Math.round(fre) + " — текст средней сложности. Упростите предложения.") : result("bad", "Удобочитаемость (Флеш–Оборнева)", "Индекс " + Math.round(fre) + " — текст трудный. Используйте короче слова и предложения."));
    return out;
  }

  var LABEL = { bad: "Проблемы", ok: "Улучшения", good: "Хорошие результаты" };
  function renderResults(el, list) {
    var html = "";
    ["bad", "ok", "good"].forEach(function (k) {
      var items = list.filter(function (r) { return r.score === k; });
      if (!items.length) return;
      html += '<details class="ys-group"' + (k !== "good" ? " open" : "") + '><summary>' + LABEL[k] + " (" + items.length + ")</summary><ul>";
      items.forEach(function (r) { html += '<li><span class="ys-bullet ' + r.score + '"></span><span><b>' + r.title + "</b>: " + r.text + "</span></li>"; });
      html += "</ul></details>";
    });
    el.innerHTML = html;
  }
  function dot(el, score) { if (el) el.className = "ys-dot " + score; }
  function bar(el, value, good, ok, max) {
    var pct = Math.min(100, value / max * 100);
    var cls = value >= good[0] && value <= good[1] ? "good" : value >= ok[0] && value <= ok[1] ? "ok" : "bad";
    el.style.width = pct + "%"; el.className = cls;
  }

  var I = { kw: $("ys-kw"), title: $("ys-title"), slug: $("ys-slug"), desc: $("ys-desc"), og: $("ys-og-img"), ogt: $("ys-og-title"), ogd: $("ys-og-desc") };
  var lastFocus = I.title;
  [I.title, I.desc].forEach(function (x) { x.addEventListener("focus", function () { lastFocus = x; }); });
  document.querySelectorAll(".ys-vars button").forEach(function (b) {
    b.addEventListener("click", function () {
      var t = b.closest(".ys-vars").classList.contains("ys-vars-d") ? I.desc : I.title;
      var s = t.selectionStart || t.value.length;
      t.value = t.value.slice(0, s) + (t.value && s && t.value[s - 1] !== " " ? " " : "") + b.dataset.var + " " + t.value.slice(s);
      t.focus(); update();
    });
  });

  function update() {
    var v = { kw: I.kw.value, title: I.title.value, desc: I.desc.value, slug: I.slug ? I.slug.value : Y.slug };
    var title = vars(v.title || Y.defaults.title || "%%title%% %%sep%% %%sitename%%");
    var desc = vars(v.desc || Y.defaults.description || "");
    var url = (Y.urlBase || "") + (v.slug === "index" ? "" : v.slug);
    var titleShown = title;
    while (px(titleShown) > 600 && titleShown.length > 3) titleShown = titleShown.slice(0, -2);
    $("ys-sn-title").textContent = titleShown + (titleShown !== title ? "…" : "");
    $("ys-sn-desc").textContent = desc ? (desc.length > 156 ? desc.slice(0, 156) + " …" : desc) : "Укажите мета-описание, иначе поисковик покажет случайный кусок текста страницы.";
    $("ys-sn-url").textContent = url.replace(/^https?:\/\//, "").replace(/\//g, " › ").replace(/ › $/, "");
    bar($("ys-bar-title"), px(title), [330, 600], [200, 650], 650);
    bar($("ys-bar-desc"), desc.length, [120, 156], [50, 170], 170);
    $("ys-kw-echo").textContent = v.kw ? "«" + v.kw + "»" : "";
    var seo = seoChecks(v), read = readChecks();
    renderResults($("ys-seo-results"), seo);
    renderResults($("ys-read-results"), read);
    var so = overall(seo), ro = overall(read);
    if (!v.kw.trim()) so = "bad";
    dot($("ys-dot-seo"), so); dot($("ys-tab-dot-seo"), so); dot($("ys-dot-read"), ro); dot($("ys-tab-dot-read"), ro);
    $("ys-seo-score").value = so; $("ys-read-score").value = ro;
    // Соцсети
    var img = I.og.value || Y.defaults.og_image || "";
    var fb = $("ys-fb-img");
    fb.style.backgroundImage = img ? "url('" + img.replace(/'/g, "%27") + "')" : "";
    fb.classList.toggle("has", !!img);
    $("ys-fb-host").textContent = host.toUpperCase();
    $("ys-fb-title").textContent = vars(I.ogt.value) || title;
    $("ys-fb-desc").textContent = vars(I.ogd.value) || desc;
  }
  Object.keys(I).forEach(function (k) { if (I[k]) I[k].addEventListener("input", update); });

  document.querySelectorAll(".ys-tabs button").forEach(function (b) {
    b.addEventListener("click", function () {
      document.querySelectorAll(".ys-tabs button").forEach(function (x) { x.classList.toggle("on", x === b); });
      document.querySelectorAll(".ys-pane").forEach(function (p) { p.hidden = p.dataset.pane !== b.dataset.tab; });
    });
  });
  document.querySelectorAll('input[name="ys_mode"]').forEach(function (r) {
    r.addEventListener("change", function () { $("ys-snippet").className = "ys-snippet " + r.value; });
  });
  $("ys-edit-toggle").addEventListener("click", function () { $("ys-editor").classList.toggle("open"); });
  $("ys-editor").classList.add("open");
  update();
})();
