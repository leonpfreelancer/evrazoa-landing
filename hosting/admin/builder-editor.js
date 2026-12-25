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

  var editor = grapesjs.init({
    container: "#gjs",
    height: "100%",
    width: "auto",
    fromElement: false,
    storageManager: false,
    protectedCss: "",
    cssIcons: "/admin/vendor/font-awesome/css/font-awesome.min.css",
    canvasCss: "body{background:#0f1a2b;color:#e8e3d9;min-height:100vh}",
    i18n: { locale: "ru", detectLocale: false, localeFallback: "en", messages: { ru: window.GJS_RU || {} } },
    projectData: VB.project || { pages: [{ component: VB.importHtml || (window.VB_TEMPLATES || {})[VB.template || "blank"] || "" }] },
    canvas: { styles: VB.canvasCss },
    deviceManager: {
      devices: [
        { id: "desktop", name: "Компьютер", width: "" },
        { id: "tablet", name: "Планшет", width: "820px", widthMedia: "992px" },
        { id: "mobile", name: "Телефон", width: "390px", widthMedia: "640px" },
      ],
    },
    selectorManager: { componentFirst: true },
    assetManager: {
      assets: VB.assets,
      upload: "/admin/builder?a=upload",
      uploadName: "files",
      multiUpload: true,
      headers: { "X-CSRF-Token": VB.csrf },
      autoAdd: true,
      embedAsBase64: false,
    },
    blockManager: { blocks: [] },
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
  editor.on("load", function () {
    var b = editor.Panels.getButton("views", "open-blocks");
    if (b) b.set("active", true);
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
  editor.Panels.addButton("options", { id: "vb-my-blocks", className: "vb-star-btn", label: "★", command: "vb-my-blocks", attributes: { title: "Мои блоки" } });

  window.vbEditor = editor;
  refreshStatus();
})();
