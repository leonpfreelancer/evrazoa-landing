// Блоки конструктора в стиле сайта «Евразия Сити Транс».
(function () {
  var M = window.VB || {};
  var wa = (M.messengers && M.messengers.whatsapp) || "https://wa.me/";
  var tg = (M.messengers && M.messengers.telegram) || "https://t.me/";
  var ico = function (path) {
    return '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' + path + "</svg>";
  };
  var I = {
    section: ico('<rect x="3" y="5" width="18" height="14" rx="1"/>'),
    c2: ico('<rect x="3" y="5" width="8" height="14"/><rect x="13" y="5" width="8" height="14"/>'),
    c3: ico('<rect x="2" y="5" width="6" height="14"/><rect x="9" y="5" width="6" height="14"/><rect x="16" y="5" width="6" height="14"/>'),
    c4: ico('<rect x="2" y="5" width="4" height="14"/><rect x="7.3" y="5" width="4" height="14"/><rect x="12.6" y="5" width="4" height="14"/><rect x="18" y="5" width="4" height="14"/>'),
    h: ico('<path d="M6 5v14M18 5v14M6 12h12"/>'),
    text: ico('<path d="M4 6h16M4 10h16M4 14h12M4 18h9"/>'),
    img: ico('<rect x="3" y="5" width="18" height="14" rx="1"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-8 8"/>'),
    btn: ico('<rect x="3" y="8" width="18" height="8" rx="1"/><path d="M8 12h8"/>'),
    video: ico('<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M10 9l5 3-5 3z"/>'),
    map: ico('<path d="M12 21s-6-5.5-6-11a6 6 0 0112 0c0 5.5-6 11-6 11z"/><circle cx="12" cy="10" r="2"/>'),
    line: ico('<path d="M3 12h18"/>'),
    space: ico('<path d="M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4"/>'),
    list: ico('<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>'),
    hero: ico('<rect x="2" y="4" width="20" height="16" rx="1"/><path d="M5 10h9M5 13h6"/><rect x="5" y="15.5" width="5" height="2"/>'),
    split: ico('<rect x="2" y="5" width="9" height="14"/><path d="M14 8h8M14 11h8M14 14h5"/>'),
    cards: ico('<rect x="2" y="6" width="6" height="12"/><rect x="9" y="6" width="6" height="12"/><rect x="16" y="6" width="6" height="12"/>'),
    car: ico('<path d="M3 16V9l3-4h10l4 5v6"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/><path d="M9 17h6"/>'),
    steps: ico('<circle cx="5" cy="12" r="2.5"/><circle cx="12" cy="12" r="2.5"/><circle cx="19" cy="12" r="2.5"/><path d="M7.5 12h2M14.5 12h2"/>'),
    faq: ico('<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 015 0c0 2-2.5 2-2.5 4M12 17h.01"/>'),
    quote: ico('<path d="M7 17c-2 0-3-1.5-3-4 0-3 2-6 5-7M17 17c-2 0-3-1.5-3-4 0-3 2-6 5-7"/>'),
    price: ico('<path d="M4 6h16M4 12h16M4 18h16M16 4v16"/>'),
    cta: ico('<rect x="2" y="6" width="20" height="12" rx="1"/><rect x="8" y="12" width="8" height="3"/><path d="M7 9h10"/>'),
    msg: ico('<path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.8A8 8 0 1121 12z"/>'),
    form: ico('<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M8 8h8M8 12h8M8 16h4"/>'),
  };

  var sec = function (inner, cls) { return '<section class="vb-section ' + (cls || "") + '"><div class="vb-container">' + inner + "</div></section>"; };
  var card = function (icon, h, t) { return '<div class="vb-card"><div class="vb-icon">' + icon + "</div><h3>" + h + "</h3><p>" + t + "</p></div>"; };
  var carCard = function (img, name, meta, text, price) {
    return '<div class="vb-card vb-car"><img src="' + img + '" alt="' + name + '"><div class="vb-car-body"><p class="vb-meta">' + meta + "</p><h3>" + name + '</h3><p class="muted">' + text + '</p><p class="vb-price">' + price + "</p></div></div>";
  };
  var formHtml = '<form class="vb-form" data-vb-form><input class="vb-hp" type="text" name="company" tabindex="-1" autocomplete="off">'
    + '<label>Ваше имя<input name="name" required maxlength="80" autocomplete="name"></label>'
    + '<label>Телефон или Telegram<input name="contact" required maxlength="80" placeholder="+7 …, @telegram"></label>'
    + '<label>Сообщение<textarea name="comment" rows="3" maxlength="1000" placeholder="Откуда и куда, дата, сколько пассажиров"></textarea></label>'
    + '<button class="btn btn-gold" type="submit">Отправить заявку</button><p class="vb-form-msg"></p></form>';

  var B = {};
  B.hero = '<section class="vb-hero" style="background-image:url(/img/hero-van.jpg)"><div class="vb-container"><p class="eyebrow">Трансфер · Автомобиль с водителем</p>'
    + "<h1>Заголовок страницы</h1><p class=\"lead\">Коротко о главном: встреча в аэропорту с табличкой, Mercedes VIP, поддержка на русском 24/7.</p>"
    + '<div class="vb-btns"><a class="btn btn-gold" href="#zayavka">Запросить цену</a><a class="btn vb-btn-outline" href="' + wa + '" target="_blank" rel="noopener">Написать в WhatsApp</a></div></div></section>';
  B.features = sec('<p class="eyebrow">Почему мы</p><h2>Преимущества</h2><div class="vb-grid">'
    + card("✦", "Встреча с табличкой", "Водитель ждёт в зоне прилёта и помогает с багажом.")
    + card("✦", "Mercedes-Benz VIP", "Чистые, новые машины: Vito, Sprinter, автобусы.")
    + card("✦", "Фиксированная цена", "Стоимость известна заранее и не меняется в пути.")
    + "</div>");
  B.fleet = sec('<p class="eyebrow">Транспорт</p><h2>Наши автомобили</h2><div class="vb-grid">'
    + carCard("/img/van-real.jpg", "Mercedes Vito VIP", "до 7 пассажиров", "Кожаный салон, Wi-Fi, вода.", "от 60 €")
    + carCard("/img/interior-1.jpg", "Mercedes Sprinter", "до 16 пассажиров", "Для групп и семей с багажом.", "от 90 €")
    + carCard("/img/interior-2.jpg", "Автобус", "до 50 пассажиров", "Экскурсии и корпоративные поездки.", "по запросу")
    + "</div>", "vb-section-alt");
  B.steps = sec('<div class="vb-center"><p class="eyebrow">Как это работает</p><h2>Четыре простых шага</h2></div><ol class="vb-steps">'
    + "<li><h3>Заявка</h3><p>Оставьте заявку на сайте или в мессенджере.</p></li>"
    + "<li><h3>Подтверждение</h3><p>Согласуем машину, время и цену.</p></li>"
    + "<li><h3>Встреча</h3><p>Водитель встречает вас с табличкой.</p></li>"
    + "<li><h3>Поездка</h3><p>Комфортно доезжаете до места.</p></li></ol>");
  B.split = sec('<div class="vb-row" style="align-items:center"><div class="vb-col"><img class="vb-img" src="/img/van-real.jpg" alt="Фото"></div>'
    + '<div class="vb-col"><p class="eyebrow">О нас</p><h2>Заголовок раздела</h2><div class="vb-text"><p>Расскажите подробнее об услуге. Этот текст можно изменить двойным кликом.</p></div>'
    + '<div class="vb-btns"><a class="btn btn-gold" href="#zayavka">Узнать цену</a></div></div></div>');
  B.faq = sec('<div class="vb-narrow" style="width:auto;max-width:820px"><p class="eyebrow">Вопросы</p><h2>Частые вопросы</h2><div class="vb-faq">'
    + "<details><summary>Сколько стоит трансфер?</summary><p>Цена зависит от маршрута и машины. Напишите нам — ответим за 5 минут.</p></details>"
    + "<details><summary>Что если рейс задержится?</summary><p>Мы отслеживаем рейс, ожидание при задержке бесплатно.</p></details>"
    + "<details><summary>Есть детские кресла?</summary><p>Да, бесплатно — укажите в заявке возраст ребёнка.</p></details>"
    + "</div></div>");
  B.reviews = sec('<p class="eyebrow">Отзывы</p><h2>Что говорят клиенты</h2><div class="vb-grid">'
    + '<figure class="vb-card vb-quote"><blockquote>«Встретили вовремя, машина чистая, водитель вежливый. Рекомендую!»</blockquote><figcaption>Анна, Москва</figcaption></figure>'
    + '<figure class="vb-card vb-quote"><blockquote>«Ездили семьёй с детьми, кресла были. Всё отлично.»</blockquote><figcaption>Игорь, Казань</figcaption></figure>'
    + '<figure class="vb-card vb-quote"><blockquote>«Заказывали тур по Каппадокии — всё организовано идеально.»</blockquote><figcaption>Мария, СПб</figcaption></figure>'
    + "</div>", "vb-section-alt");
  B.prices = sec('<div class="vb-narrow" style="width:auto;max-width:900px"><p class="eyebrow">Цены</p><h2>Стоимость трансфера</h2><table class="vb-table"><thead><tr><th>Маршрут</th><th>Vito</th><th>Sprinter</th></tr></thead><tbody>'
    + "<tr><td>Аэропорт IST — центр</td><td>60 €</td><td>90 €</td></tr><tr><td>Аэропорт SAW — центр</td><td>70 €</td><td>100 €</td></tr><tr><td>Стамбул — Бурса</td><td>150 €</td><td>200 €</td></tr>"
    + '</tbody></table><p class="muted" style="margin-top:16px">Цены указаны за машину, а не за человека.</p></div>');
  B.cta = '<section class="vb-section vb-cta"><div class="vb-container"><h2>Готовы забронировать?</h2><p class="lead">Ответим за 5 минут в WhatsApp или Telegram.</p>'
    + '<div class="vb-btns"><a class="vb-msgr vb-msgr-wa" href="' + wa + '" target="_blank" rel="noopener">WhatsApp</a><a class="vb-msgr vb-msgr-tg" href="' + tg + '" target="_blank" rel="noopener">Telegram</a></div></div></section>';
  B.booking = '<section class="vb-section" id="zayavka"><div class="vb-container"><div class="vb-row" style="align-items:flex-start"><div class="vb-col"><p class="eyebrow">Заявка</p><h2>Рассчитаем стоимость</h2>'
    + '<p class="lead">Оставьте контакт — пришлём цену и свободные машины.</p><div class="vb-btns"><a class="vb-msgr vb-msgr-wa" href="' + wa + '" target="_blank" rel="noopener">WhatsApp</a><a class="vb-msgr vb-msgr-tg" href="' + tg + '" target="_blank" rel="noopener">Telegram</a></div></div>'
    + '<div class="vb-col">' + formHtml + "</div></div></div></section>";
  B.article = sec('<div class="vb-narrow" style="width:auto;max-width:820px"><p class="eyebrow">Статья</p><h1>Заголовок статьи</h1><div class="vb-text vb-rich" style="margin-top:28px">'
    + "<p>Вступление: о чём эта страница и чем она полезна читателю.</p><h2>Подзаголовок</h2><p>Основной текст. Выделите слово, чтобы сделать его жирным, курсивом или ссылкой.</p>"
    + "<ul><li>Первый пункт списка</li><li>Второй пункт списка</li></ul><h2>Ещё раздел</h2><p>Продолжение текста.</p></div></div>");

  window.VB_BLOCKS = [
    { id: "section", label: "Секция", category: "Структура", media: I.section, content: sec('<h2>Заголовок секции</h2><div class="vb-text"><p>Текст секции.</p></div>') },
    { id: "section-alt", label: "Секция (тёмная)", category: "Структура", media: I.section, content: sec('<h2>Заголовок секции</h2><div class="vb-text"><p>Текст секции.</p></div>', "vb-section-alt") },
    { id: "section-light", label: "Секция (светлая)", category: "Структура", media: I.section, content: sec('<h2>Заголовок секции</h2><div class="vb-text"><p>Текст секции.</p></div>', "vb-section-light") },
    { id: "cols2", label: "2 колонки", category: "Структура", media: I.c2, content: '<div class="vb-row"><div class="vb-col"></div><div class="vb-col"></div></div>' },
    { id: "cols3", label: "3 колонки", category: "Структура", media: I.c3, content: '<div class="vb-row"><div class="vb-col"></div><div class="vb-col"></div><div class="vb-col"></div></div>' },
    { id: "cols4", label: "4 колонки", category: "Структура", media: I.c4, content: '<div class="vb-row"><div class="vb-col"></div><div class="vb-col"></div><div class="vb-col"></div><div class="vb-col"></div></div>' },
    { id: "spacer", label: "Отступ", category: "Структура", media: I.space, content: '<div class="vb-spacer"></div>' },
    { id: "divider", label: "Линия", category: "Структура", media: I.line, content: '<hr class="vb-divider">' },

    { id: "heading", label: "Заголовок", category: "Основные", media: I.h, content: "<h2>Заголовок</h2>" },
    { id: "eyebrow", label: "Надзаголовок", category: "Основные", media: I.h, content: '<p class="eyebrow">Надзаголовок</p>' },
    { id: "text", label: "Текст", category: "Основные", media: I.text, content: '<div class="vb-text"><p>Двойной клик — и пишите текст. Выделите слово, чтобы сделать его жирным или ссылкой.</p></div>' },
    { id: "list", label: "Список", category: "Основные", media: I.list, content: '<div class="vb-text vb-rich"><ul><li>Пункт списка</li><li>Пункт списка</li><li>Пункт списка</li></ul></div>' },
    { id: "image", label: "Картинка", category: "Основные", media: I.img, activate: true, content: { type: "image", classes: ["vb-img"], attributes: { alt: "" } } },
    { id: "button", label: "Кнопка", category: "Основные", media: I.btn, content: '<a class="btn btn-gold" href="#zayavka">Кнопка</a>' },
    { id: "button2", label: "Кнопка (контур)", category: "Основные", media: I.btn, content: '<a class="btn vb-btn-outline" href="#">Кнопка</a>' },
    { id: "video", label: "Видео", category: "Основные", media: I.video, content: { type: "video", provider: "yt", videoId: "", classes: ["vb-video"] } },
    { id: "map", label: "Карта", category: "Основные", media: I.map, content: { type: "map", address: "Стамбул, Таксим", classes: ["vb-map"] } },

    { id: "hero", label: "Первый экран", category: "Готовые блоки", media: I.hero, content: B.hero },
    { id: "split", label: "Текст и фото", category: "Готовые блоки", media: I.split, content: B.split },
    { id: "features", label: "Преимущества", category: "Готовые блоки", media: I.cards, content: B.features },
    { id: "fleet", label: "Машины", category: "Готовые блоки", media: I.car, content: B.fleet },
    { id: "steps", label: "Шаги", category: "Готовые блоки", media: I.steps, content: B.steps },
    { id: "prices", label: "Цены", category: "Готовые блоки", media: I.price, content: B.prices },
    { id: "faq", label: "Вопросы и ответы", category: "Готовые блоки", media: I.faq, content: B.faq },
    { id: "reviews", label: "Отзывы", category: "Готовые блоки", media: I.quote, content: B.reviews },
    { id: "cta", label: "Призыв + мессенджеры", category: "Готовые блоки", media: I.cta, content: B.cta },
    { id: "messengers", label: "Кнопки мессенджеров", category: "Готовые блоки", media: I.msg, content: '<div class="vb-btns"><a class="vb-msgr vb-msgr-wa" href="' + wa + '" target="_blank" rel="noopener">WhatsApp</a><a class="vb-msgr vb-msgr-tg" href="' + tg + '" target="_blank" rel="noopener">Telegram</a></div>' },
    { id: "booking", label: "Заявка (форма)", category: "Готовые блоки", media: I.form, content: B.booking },
    { id: "form", label: "Только форма", category: "Готовые блоки", media: I.form, content: formHtml },
    { id: "article", label: "Статья", category: "Готовые блоки", media: I.text, content: B.article },
  ];

  window.VB_TEMPLATES = {
    landing: B.hero + B.features + B.fleet + B.steps + B.faq + B.booking,
    text: B.article + B.cta,
    blank: sec("<h1>Новая страница</h1><div class=\"vb-text\" style=\"margin-top:20px\"><p>Перетащите блоки слева или справа из панели «Блоки».</p></div>"),
  };
})();
