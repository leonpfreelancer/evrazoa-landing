// Редактор страницы на GrapesJS: сохранение черновика, публикация, свои блоки, устройства.
(function () {
  var VB = window.VB;
  var $ = function (s) { return document.querySelector(s); };
  var statusEl = $("#vb-status");
  var state = { dirty: false, saving: false, published: VB.published, pubDirty: VB.dirty, timer: null };

  function setStatus(text, kind) { statusEl.textContent = text; statusEl.className = "vb-status " + (kind || ""); }
  function refreshStatus() {
    if (state.saving) return setStatus("Сохраняю…");
    if (state.dirty) return setStatus("Есть несохранённые изменения", "warn");
    if (!state.published) return setStatus("Черновик — на сайте не опубликована", "warn");
    if (state.pubDirty) return setStatus("Опубликована · есть правки, не выложенные на сайт", "warn");
    setStatus("Опубликована · на сайте актуальная версия", "ok");
  }

  // Русские названия свойств стилей и элементов (в стандартном переводе их нет).
  var RU = window.GJS_RU || {};
  RU.styleManager = Object.assign({}, RU.styleManager, {
    properties: {
      "float": "Обтекание", display: "Отображение", position: "Позиция", top: "Сверху", right: "Справа", left: "Слева", bottom: "Снизу",
      width: "Ширина", height: "Высота", "max-width": "Макс. ширина", "min-height": "Мин. высота", margin: "Внешний отступ", padding: "Внутренний отступ",
      "margin-top": "Сверху", "margin-right": "Справа", "margin-bottom": "Снизу", "margin-left": "Слева",
      "padding-top": "Сверху", "padding-right": "Справа", "padding-bottom": "Снизу", "padding-left": "Слева",
      "font-family": "Шрифт", "font-size": "Размер шрифта", "font-weight": "Насыщенность", "letter-spacing": "Межбуквенный интервал", color: "Цвет текста",
      "line-height": "Высота строки", "text-align": "Выравнивание", "text-shadow": "Тень текста", "text-decoration": "Оформление текста", "text-transform": "Регистр",
      "border-radius": "Скругление", "border-radius-c": "Скругление", border: "Рамка", "border-width": "Толщина", "border-style": "Стиль", "border-color": "Цвет",
      "box-shadow": "Тень", background: "Фон", "background-color": "Цвет фона", "background-image": "Картинка фона", opacity: "Прозрачность",
      transition: "Анимация", perspective: "Перспектива", transform: "Трансформация", "flex-direction": "Направление", "flex-wrap": "Перенос",
      "justify-content": "По горизонтали", "align-items": "По вертикали", "align-content": "Строки", order: "Порядок", "flex-basis": "Базовый размер",
      "flex-grow": "Растягивание", "flex-shrink": "Сжатие", "align-self": "Выравнивание себя", gap: "Промежуток", "object-fit": "Вписать картинку"
    },
  });
  RU.domComponents = Object.assign({}, RU.domComponents, { names: Object.assign({ "": "Элемент", wrapper: "Страница", text: "Текст", link: "Ссылка", image: "Картинка", video: "Видео", map: "Карта", table: "Таблица", row: "Строка", cell: "Ячейка", form: "Форма", input: "Поле", textarea: "Поле", select: "Список", button: "Кнопка", label: "Подпись" }, (RU.domComponents || {}).names) });
  var TAGS = { section: "Секция", div: "Блок", main: "Блок", header: "Шапка", footer: "Подвал", nav: "Меню", ul: "Список", ol: "Список", li: "Пункт", h1: "Заголовок H1", h2: "Заголовок H2", h3: "Заголовок H3", h4: "Заголовок H4", p: "Абзац", a: "Ссылка", span: "Текст", figure: "Блок", blockquote: "Цитата", details: "Вопрос", summary: "Вопрос (заголовок)", hr: "Линия", img: "Картинка", form: "Форма", label: "Поле формы", button: "Кнопка", svg: "Иконка", table: "Таблица", tr: "Строка", td: "Ячейка", th: "Ячейка" };

  var editor = grapesjs.init({
    container: "#gjs",
    height: "100%",
    width: "auto",
    fromElement: false,
    storageManager: false,
    protectedCss: "",
    cssIcons: "/admin/vendor/font-awesome/css/font-awesome.min.css",
    canvasCss: "body{background:#0f1a2b;color:#e8e3d9;min-height:100vh}",
    i18n: { locale: "ru", detectLocale: false, localeFallback: "en", messages: { ru: RU } },
    projectData: VB.project || { pages: [{ component: VB.importHtml || (window.VB_TEMPLATES || {})[VB.template || "blank"] || "" }] },
    canvas: { styles: VB.canvasCss },
    deviceManager: {
      devices: [
        { id: "desktop", name: "Компьютер", width: "" },
        { id: "tablet", name: "Планшет", width: "820px", widthMedia: "992px" },
        { id: "mobile", name: "Телефон", width: "390px", widthMedia: "640px" },
      ],
    },
    panels: { defaults: [] },
    selectorManager: { componentFirst: true },
    styleManager: { appendTo: "#bx-styles" },
    traitManager: { appendTo: "#bx-traits" },
    layerManager: { appendTo: "#bx-layers" },
    assetManager: {
      assets: VB.assets,
      upload: "/admin/builder?a=upload",
      uploadName: "files",
      multiUpload: true,
      headers: { "X-CSRF-Token": VB.csrf },
      autoAdd: true,
      embedAsBase64: false,
    },
    blockManager: { appendTo: "#bx-blocks", blocks: [] },
    richTextEditor: { custom: false },
  });

  // ---------- блоки ----------
  var bm = editor.BlockManager;
  (window.VB_BLOCKS || []).forEach(function (b) { bm.add(b.id, b); });
  function addUserBlocks(list) {
    bm.getAll().filter(function (b) { return String(b.get("id")).indexOf("user-") === 0; }).forEach(function (b) { bm.remove(b.get("id")); });
    (list || []).forEach(function (b) {
      bm.add("user-" + b.id, {
        label: b.label, category: "Мои блоки",
        media: '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.5 6.7 19.4l1.2-6L3.4 9.3l6-.7z"/></svg>',
        content: b.html + (b.css ? "<style>" + b.css + "</style>" : ""),
      });
    });
  }
  addUserBlocks(VB.blocks);

  editor.on("device:select", function () {
    var id = editor.getDevice();
    document.querySelectorAll(".vb-devices button").forEach(function (x) { x.classList.toggle("on", x.dataset.device === id); });
  });
  // Понятные имена в «Структуре»: по тегу, а для блоков сайта — по их классу.
  var CLS = { "vb-hero": "Первый экран", "vb-section": "Секция", "vb-row": "Колонки", "vb-col": "Колонка", "vb-card": "Карточка", "vb-grid": "Сетка карточек", "vb-form": "Форма заявки", "vb-faq": "Вопросы и ответы", "vb-steps": "Шаги", "vb-btns": "Кнопки", "vb-container": "Контейнер", "hero": "Первый экран", "container": "Контейнер", "btn": "Кнопка" };
  function nameIt(c) {
    if (!c || c.get("name") || c.get("custom-name")) return;
    var cls = (c.getClasses ? c.getClasses() : []).find(function (k) { return CLS[k]; });
    var label = cls ? CLS[cls] : TAGS[String(c.get("tagName") || "").toLowerCase()];
    if (label) c.set("name", label, { silent: true });
  }
  function nameAll(c) { nameIt(c); c.components().forEach(nameAll); }
  editor.on("component:add", function (c) { nameAll(c); });
  editor.on("load", function () {
    nameAll(editor.getWrapper());
    try {
      var ff = editor.StyleManager.getProperty("typography", "font-family");
      if (ff) ff.set("options", [
        { id: "", label: "Как на сайте" },
        { id: "'Cormorant Garamond', Georgia, serif", label: "Cormorant Garamond (заголовки сайта)" },
        { id: "Jost, system-ui, sans-serif", label: "Jost (текст сайта)" },
        { id: "Arial, Helvetica, sans-serif", label: "Arial" },
        { id: "Georgia, serif", label: "Georgia" },
        { id: "'Times New Roman', serif", label: "Times New Roman" },
        { id: "Verdana, sans-serif", label: "Verdana" },
      ]);
    } catch (_) {}
    editor.runCommand("core:component-outline");
    refreshStatus();
    setTimeout(function () { state.dirty = false; refreshStatus(); editor.UndoManager.clear(); }, 300);
  });

  // ---------- сохранение ----------
  function payload(manual) {
    var html = editor.getHtml().replace(/^\s*<body[^>]*>/i, "").replace(/<\/body>\s*$/i, "");
    return { id: VB.id, project: editor.getProjectData(), html: html, css: editor.getCss(), manual: !!manual };
  }
  function post(action, body) {
    return fetch("/admin/builder?a=" + action, {
      method: "POST", credentials: "same-origin",
      headers: { "content-type": "application/json", "X-CSRF-Token": VB.csrf },
      body: JSON.stringify(body),
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) {
        if (!r.ok) throw new Error(d.error || "Ошибка " + r.status);
        return d;
      });
    });
  }
  function save(action, manual) {
    clearTimeout(state.timer);
    state.saving = true; refreshStatus();
    var wasDirty = state.dirty;
    state.dirty = false;
    return post(action, payload(manual)).then(function (d) {
      state.saving = false; state.published = d.published; state.pubDirty = d.dirty; refreshStatus();
      return d;
    }).catch(function (e) {
      state.saving = false; state.dirty = state.dirty || wasDirty;
      setStatus("Не сохранено: " + e.message, "err");
      throw e;
    });
  }
  editor.on("update", function () {
    state.dirty = true; refreshStatus();
    clearTimeout(state.timer);
    state.timer = setTimeout(function () { if (state.dirty && !state.saving) save("save", false).catch(function () {}); }, 5000);
  });
  window.addEventListener("beforeunload", function (e) { if (state.dirty || state.saving) { e.preventDefault(); e.returnValue = ""; } });
  document.addEventListener("keydown", function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "s") { e.preventDefault(); save("save", true).catch(function () {}); }
  });

  $("#vb-save").addEventListener("click", function () { save("save", true).then(function () { setStatus("Сохранено", "ok"); setTimeout(refreshStatus, 1500); }).catch(function () {}); });
  $("#vb-publish").addEventListener("click", function () {
    var btn = this; btn.disabled = true;
    save("publish", true).then(function (d) {
      setStatus("Опубликовано на сайте", "ok");
      var a = document.createElement("a"); a.href = d.url; a.target = "_blank"; a.rel = "noopener"; a.textContent = " Открыть"; statusEl.appendChild(a);
    }).catch(function () {}).then(function () { btn.disabled = false; });
  });
  $("#vb-preview").addEventListener("click", function () {
    var w = window.open("about:blank", "_blank");
    save("save", false).then(function () { if (w) w.location = "/admin/builder?a=preview&id=" + VB.id + "&t=" + Date.now(); }).catch(function () { if (w) w.close(); });
  });
  $("#vb-undo").addEventListener("click", function () { editor.UndoManager.undo(); });
  $("#vb-redo").addEventListener("click", function () { editor.UndoManager.redo(); });

  // ---------- устройства ----------
  document.querySelectorAll(".vb-devices button").forEach(function (b) {
    b.addEventListener("click", function () {
      document.querySelectorAll(".vb-devices button").forEach(function (x) { x.classList.toggle("on", x === b); });
      editor.setDevice(b.dataset.device);
    });
  });

  // ---------- «Сохранить как блок» ----------
  editor.Commands.add("vb-save-block", {
    run: function (ed) {
      var c = ed.getSelected();
      if (!c) return;
      var label = window.prompt("Название блока для раздела «Мои блоки»:", "");
      if (!label) return;
      var css = "";
      try { css = ed.getCss({ component: c, keepUnusedStyles: false }); } catch (_) {}
      post("block_save", { label: label, html: c.toHTML(), css: css })
        .then(function (d) { addUserBlocks(d.blocks); setStatus("Блок «" + label + "» сохранён в «Мои блоки»", "ok"); setTimeout(refreshStatus, 2500); })
        .catch(function (e) { setStatus(e.message, "err"); });
    },
  });
  editor.on("component:selected", function (c) {
    var tb = c.get("toolbar") || [];
    if (!tb.some(function (t) { return t.command === "vb-save-block"; })) {
      c.set("toolbar", [{ label: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.5 6.7 19.4l1.2-6L3.4 9.3l6-.7z"/></svg>', attributes: { title: "Сохранить как блок" }, command: "vb-save-block" }].concat(tb));
    }
  });

  // ---------- управление «Моими блоками» ----------
  editor.Commands.add("vb-my-blocks", {
    run: function (ed) {
      var list = bm.getAll().filter(function (b) { return String(b.get("id")).indexOf("user-") === 0; });
      var box = document.createElement("div");
      box.className = "vb-myblocks";
      if (!list.length) box.innerHTML = "<p>Своих блоков пока нет. Выделите любой элемент на странице и нажмите ★ в его панели — он сохранится сюда и будет доступен на всех страницах.</p>";
      list.forEach(function (b) {
        var row = document.createElement("div");
        row.className = "vb-myblock";
        var name = document.createElement("span"); name.textContent = b.get("label");
        var del = document.createElement("button"); del.textContent = "Удалить"; del.type = "button";
        del.onclick = function () {
          if (!window.confirm("Удалить блок «" + b.get("label") + "»? На уже созданных страницах он останется.")) return;
          post("block_delete", { id: String(b.get("id")).slice(5) }).then(function (d) { addUserBlocks(d.blocks); row.remove(); });
        };
        row.appendChild(name); row.appendChild(del); box.appendChild(row);
      });
      ed.Modal.open({ title: "Мои блоки", content: box });
      ed.Modal.onceClose(function () { ed.stopCommand("vb-my-blocks"); });
    },
  });

  // ---------- интерфейс в духе Bricks ----------
  var paneEls = $("#bx-elements"), paneSet = $("#bx-settings"), structure = $("#bx-structure");
  function showSettings(c) {
    paneEls.hidden = true; paneSet.hidden = false;
    $("#bx-el-name").textContent = (c && (c.getName ? c.getName() : c.get("type"))) || "Элемент";
    document.querySelector('[data-panel="elements"]').classList.remove("on");
  }
  function showElements() {
    paneSet.hidden = true; paneEls.hidden = false;
    document.querySelector('[data-panel="elements"]').classList.add("on");
  }
  editor.on("component:selected", function (c) { showSettings(c); });
  editor.on("component:deselected", function () { if (!editor.getSelected()) showElements(); });
  $("#bx-close").addEventListener("click", function () { editor.select(null); showElements(); });
  document.querySelector('[data-panel="elements"]').addEventListener("click", function () { editor.select(null); showElements(); });
  document.querySelector('[data-panel="structure"]').addEventListener("click", function () {
    structure.hidden = !structure.hidden; this.classList.toggle("on", !structure.hidden);
    setTimeout(function () { editor.refresh(); }, 0);
  });
  document.querySelectorAll(".bx-tabs button").forEach(function (b) {
    b.addEventListener("click", function () {
      document.querySelectorAll(".bx-tabs button").forEach(function (x) { x.classList.toggle("on", x === b); });
      $("#bx-tab-content").hidden = b.dataset.tab !== "content";
      $("#bx-tab-style").hidden = b.dataset.tab !== "style";
    });
  });
  $("#bx-search").addEventListener("input", function () {
    var q = this.value.trim().toLowerCase();
    var all = bm.getAll();
    bm.render(q ? all.filter(function (b) { return String(b.get("label")).toLowerCase().indexOf(q) !== -1; }) : all.models);
  });
  $("#bx-myblocks").addEventListener("click", function () { editor.runCommand("vb-my-blocks"); });
  $("#bx-code").addEventListener("click", function () { editor.runCommand("core:open-code"); });
  $("#bx-outline").classList.add("on");
  $("#bx-outline").addEventListener("click", function () {
    var on = editor.Commands.isActive("core:component-outline");
    on ? editor.stopCommand("core:component-outline") : editor.runCommand("core:component-outline");
    this.classList.toggle("on", !on);
  });

  window.vbEditor = editor;
  refreshStatus();
})();
