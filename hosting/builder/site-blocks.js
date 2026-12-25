// Формы заявок на страницах конструктора: отправка в /api/booking (Telegram / почта из api/config.php).
(function () {
  document.addEventListener("submit", function (e) {
    var f = e.target;
    if (!f || !f.matches || !f.matches("form[data-vb-form]")) return;
    e.preventDefault();
    var msg = f.querySelector(".vb-form-msg");
    var btn = f.querySelector("button[type=submit],button:not([type])");
    var data = { form: f.getAttribute("data-vb-form") === "full" ? "full" : "short", page: location.pathname };
    Array.prototype.forEach.call(f.elements, function (el) { if (el.name) data[el.name] = el.value; });
    if (data.company) return; // ловушка для ботов
    var say = function (t, cls) { if (msg) { msg.textContent = t; msg.className = "vb-form-msg " + (cls || ""); } };
    if (btn) btn.disabled = true;
    say("Отправляем…");
    fetch("/api/booking", { method: "POST", headers: { "content-type": "application/json" }, body: JSON.stringify(data) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (x) {
        if (x.ok) { f.reset(); say("Спасибо! Заявка отправлена, мы свяжемся с вами в ближайшее время.", "ok");
          try { if (window.ym) document.dispatchEvent(new CustomEvent("vb:lead")); } catch (_) {} }
        else say(x.d && x.d.error === "too many requests" ? "Заявка уже отправлена, подождите немного." : "Не получилось отправить. Напишите нам в WhatsApp или Telegram.", "err");
      })
      .catch(function () { say("Нет связи. Напишите нам в WhatsApp или Telegram.", "err"); })
      .then(function () { if (btn) btn.disabled = false; });
  });
})();
