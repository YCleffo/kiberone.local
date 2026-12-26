(function () {
  // Мобильный drawer: плавающий бургер выезжает поверх всего и открывает
  // обычное боковое меню PC-версии.
  const drawerToggle = document.getElementById("sidebarDrawerToggle");
  const drawerBackdrop = document.getElementById("sidebarBackdrop");
  const drawerHeader = document.querySelector(".header");

  const isDrawerOpen = () => document.body.classList.contains("sidebar-drawer-open");

  const setDrawer = (open) => {
    document.body.classList.toggle("sidebar-drawer-open", open);
    drawerToggle?.setAttribute("aria-expanded", String(open));
    drawerToggle?.setAttribute("aria-label", open ? "Закрыть меню" : "Открыть меню");
  };

  window.KiberOneCloseSidebarDrawer = () => setDrawer(false);

  drawerToggle?.addEventListener("click", () => setDrawer(!isDrawerOpen()));
  drawerBackdrop?.addEventListener("click", () => setDrawer(false));
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") setDrawer(false);
  });
  drawerHeader?.addEventListener("click", (event) => {
    if (event.target.closest(".nav__links a, .nav__utilities a, .brand-header, .user-card")) {
      setDrawer(false);
    }
  });
  window.addEventListener("resize", () => {
    if (window.innerWidth > 1024) setDrawer(false);
  });

  const settings = { ...window.KiberOneAdminSettings };
  const savedSettings = { ...settings };
  let saveQueue = Promise.resolve();

  function renderAdminSettings() {
    const root = document.documentElement;
    root.dataset.theme = settings.theme;
    root.style.setProperty("--ui-radius", settings.uiRadius + "px");
    root.style.setProperty("--ui-spacing-scale", settings.uiSpacing / 100);
    root.classList.toggle("sidebar-collapsed", settings.sidebarCollapsed);
    root.classList.toggle("hide-logo", settings.hideLogo);
    root.classList.toggle("hide-profile", settings.hideProfile);
    root.classList.toggle("animations-disabled", !settings.enableAnimations);
    root.classList.toggle("table-density-compact", settings.tableDensity === "compact");
    root.classList.toggle("layout-fixed", settings.layoutContainer === "fixed");

    for (const control of document.querySelectorAll("[data-admin-setting]")) {
      const value = settings[control.dataset.adminSetting];
      if (control.type === "checkbox") {
        control.checked = control.dataset.invert ? !value : Boolean(value);
      } else if (control.type === "radio") {
        control.checked = control.value === value;
      } else if (control.value !== String(value)) {
        control.value = String(value);
      }
    }
    for (const output of document.querySelectorAll("[data-admin-value]")) {
      output.value = settings[output.dataset.adminValue] + output.dataset.unit;
    }
    document.querySelector('meta[name="theme-color"]')?.setAttribute(
      "content", getComputedStyle(root).getPropertyValue("--surface-primary").trim()
    );
    syncAdminDropdowns();
  }

  // Глобальный компонент дропдауна для бэкенда: прогрессивно улучшает select'ы
  // с атрибутом data-admin-dropdown; нативный select остаётся источником истины
  // и продолжает работать без JS.
  const adminDropdowns = [];

  function syncAdminDropdowns() {
    for (const dropdown of adminDropdowns) dropdown.sync();
  }

  function swatchColors(option) {
    return (option?.dataset.swatches || "")
      .split(";")
      .map((color) => color.trim())
      .filter(Boolean)
      .slice(0, 3);
  }

  function initAdminDropdown(select) {
    if (select.dataset.adminDropdownInit) return;
    select.dataset.adminDropdownInit = "1";
    select.classList.add("is-visually-hidden-select");

    const wrapper = document.createElement("div");
    wrapper.className = "admin-dropdown";
    select.parentNode.insertBefore(wrapper, select);
    wrapper.appendChild(select);

    const button = document.createElement("button");
    button.type = "button";
    button.className = "admin-dropdown__button";
    button.setAttribute("aria-haspopup", "listbox");
    button.setAttribute("aria-expanded", "false");
    const value = document.createElement("span");
    value.className = "admin-dropdown__value";
    button.appendChild(value);
    const chevron = document.createElement("span");
    chevron.className = "admin-dropdown__chevron";
    chevron.setAttribute("aria-hidden", "true");
    button.appendChild(chevron);
    wrapper.appendChild(button);

    const list = document.createElement("ul");
    list.className = "admin-dropdown__list";
    list.setAttribute("role", "listbox");
    list.hidden = true;
    wrapper.appendChild(list);

    for (const option of select.options) {
      const item = document.createElement("li");
      item.className = "admin-dropdown__option";
      item.setAttribute("role", "option");
      item.dataset.value = option.value;
      const swatches = document.createElement("span");
      swatches.className = "admin-dropdown__swatches";
      for (const color of swatchColors(option)) {
        const dot = document.createElement("span");
        dot.className = "admin-dropdown__swatch";
        dot.style.background = color;
        swatches.appendChild(dot);
      }
      item.appendChild(swatches);
      const label = document.createElement("span");
      label.className = "admin-dropdown__option-label";
      label.textContent = option.textContent;
      item.appendChild(label);
      item.addEventListener("click", () => choose(item.dataset.value));
      list.appendChild(item);
    }

    let activeIndex = 0;

    function fillValue() {
      const option = select.options[select.selectedIndex];
      value.textContent = "";
      const swatches = document.createElement("span");
      swatches.className = "admin-dropdown__swatches";
      for (const color of swatchColors(option)) {
        const dot = document.createElement("span");
        dot.className = "admin-dropdown__swatch";
        dot.style.background = color;
        swatches.appendChild(dot);
      }
      value.appendChild(swatches);
      const label = document.createElement("span");
      label.className = "admin-dropdown__option-label";
      label.textContent = option ? option.textContent : "";
      value.appendChild(label);
    }

    function sync() {
      fillValue();
      for (const item of list.children) {
        item.setAttribute("aria-selected", String(item.dataset.value === select.value));
      }
    }

    function close() {
      list.hidden = true;
      button.setAttribute("aria-expanded", "false");
      wrapper.classList.remove("is-open");
    }

    function closeAll() {
      for (const dropdown of adminDropdowns) dropdown.close();
    }

    function selectedIndex() {
      return Array.from(list.children).findIndex((item) => item.dataset.value === select.value);
    }

    function focusIndex(index) {
      const items = Array.from(list.children);
      if (!items.length) return;
      activeIndex = Math.max(0, Math.min(items.length - 1, index));
      items.forEach((item, i) => item.classList.toggle("is-active", i === activeIndex));
      items[activeIndex].scrollIntoView({ block: "nearest" });
    }

    function open() {
      closeAll();
      list.hidden = false;
      button.setAttribute("aria-expanded", "true");
      wrapper.classList.add("is-open");
      focusIndex(Math.max(0, selectedIndex()));
    }

    function choose(nextValue) {
      if (select.value !== nextValue) {
        select.value = nextValue;
        select.dispatchEvent(new Event("change", { bubbles: true }));
      }
      sync();
      close();
      button.focus();
    }

    button.addEventListener("click", () => (list.hidden ? open() : close()));
    button.addEventListener("keydown", (event) => {
      if (event.key === "ArrowDown" || event.key === "ArrowUp") {
        event.preventDefault();
        if (list.hidden) open();
        focusIndex(activeIndex + (event.key === "ArrowDown" ? 1 : -1));
      } else if (event.key === "Enter" || event.key === " ") {
        if (!list.hidden) {
          event.preventDefault();
          choose(list.children[activeIndex].dataset.value);
        }
      } else if (event.key === "Escape" && !list.hidden) {
        event.preventDefault();
        close();
        button.focus();
      }
    });
    document.addEventListener("click", (event) => {
      if (!wrapper.contains(event.target)) close();
    });
    select.addEventListener("change", sync);

    adminDropdowns.push({ sync, close });
    sync();
  }

  function initAdminDropdowns(root) {
    for (const select of (root || document).querySelectorAll("select[data-admin-dropdown]")) {
      initAdminDropdown(select);
    }
  }

  function saveSettingsToDb(patch) {
    const requestKey = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, "0")).join("");
    Object.assign(settings, patch);
    renderAdminSettings();
    saveQueue = saveQueue.then(async () => {
      try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        const options = {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken, "Idempotency-Key": requestKey },
          body: JSON.stringify(patch),
        };
        let response;
        try {
          response = await fetch(window.KiberOneSaveSettingsUrl, options);
        } catch {
          response = await fetch(window.KiberOneSaveSettingsUrl, options);
        }
        const data = await response.json();
        if (!response.ok || data.status !== "success") throw new Error("Save failed");
        Object.assign(savedSettings, data.settings);
        for (const [key, value] of Object.entries(patch)) {
          if (settings[key] === value) settings[key] = savedSettings[key];
        }
        renderAdminSettings();
        window.KiberOneToast?.("Настройки сохранены");
      } catch {
        for (const [key, value] of Object.entries(patch)) {
          if (settings[key] === value) settings[key] = savedSettings[key];
        }
        renderAdminSettings();
        window.KiberOneToast?.("Не удалось сохранить настройки", "error");
      }
    });
    return saveQueue;
  }

  function settingValue(control) {
    if (control.type === "checkbox") return control.dataset.invert ? !control.checked : control.checked;
    if (control.type === "range" || control.dataset.adminSetting === "pageSize") return Number(control.value);
    return control.value;
  }

  document.addEventListener("input", (event) => {
    const control = event.target;
    if (control.matches('input[type="range"][data-admin-setting]')) {
      settings[control.dataset.adminSetting] = settingValue(control);
      renderAdminSettings();
    }
  });
  document.addEventListener("change", (event) => {
    const control = event.target;
    if (!control.matches("[data-admin-setting]") || (control.type === "radio" && !control.checked)) return;
    saveSettingsToDb({ [control.dataset.adminSetting]: settingValue(control) });
  });
  document.addEventListener("click", (event) => {
    if (event.target.closest("[data-admin-reset]")) saveSettingsToDb(window.KiberOneAdminDefaults);
  });
  renderAdminSettings();
  initAdminDropdowns();
  document.addEventListener("pjax:end", () => initAdminDropdowns());

  // Один тултип для всей панели, включая элементы, загруженные через PJAX.
  const tooltipEl = document.createElement("div");
  tooltipEl.className = "admin-tooltip";
  tooltipEl.setAttribute("role", "tooltip");
  tooltipEl.hidden = true;
  document.body.appendChild(tooltipEl);
  let tooltipTarget = null;
  let tooltipNativeTitle = null;

  function findTooltipTarget(target) {
    if (!(target instanceof Element) || target.closest(".user-hint-trigger")) return null;
    return target.closest("[data-tooltip], [hint-u]") ||
      (tooltipTarget?.contains(target) ? tooltipTarget : target.closest("[title]")) ||
      target.closest("button[aria-label], a[aria-label], [role=button][aria-label]");
  }

  function positionTooltip(point) {
    const { width, height } = tooltipEl.getBoundingClientRect();
    const margin = 8;
    const gap = 10;
    const x = point.clientX;
    const y = point.clientY;
    const left = x + gap + width <= window.innerWidth - margin ? x + gap : x - gap - width;
    const top = y + gap + height <= window.innerHeight - margin ? y + gap : y - gap - height;
    tooltipEl.style.left = Math.max(margin, Math.min(left, window.innerWidth - width - margin)) + "px";
    tooltipEl.style.top = Math.max(margin, Math.min(top, window.innerHeight - height - margin)) + "px";
  }

  function hideTooltip() {
    if (tooltipNativeTitle !== null && !tooltipTarget.hasAttribute("title")) {
      tooltipTarget.setAttribute("title", tooltipNativeTitle);
    }
    tooltipNativeTitle = null;
    tooltipTarget = null;
    tooltipEl.hidden = true;
    if (tooltipEl.parentNode !== document.body) document.body.appendChild(tooltipEl);
  }

  function showTooltip(target, point) {
    const el = findTooltipTarget(target);
    if (!el) {
      hideTooltip();
      return;
    }
    if (el !== tooltipTarget) {
      hideTooltip();
      tooltipTarget = el;
      tooltipNativeTitle = el.getAttribute("title");
      if (tooltipNativeTitle !== null) el.removeAttribute("title");
      const text = (el.dataset.tooltip || el.getAttribute("hint-u") || tooltipNativeTitle ||
        el.getAttribute("aria-label") || "").trim();
      tooltipEl.textContent = text;
      if (!text) return;
      const dialog = el.closest("dialog[open]");
      if (dialog) dialog.appendChild(tooltipEl);
    }
    if (!tooltipEl.textContent) return;
    tooltipEl.hidden = false;
    positionTooltip(point);
  }

  function onTooltipPointer(event) {
    if (event.pointerType === "touch" || event.buttons) return;
    showTooltip(event.target, event);
  }

  document.addEventListener("pointerover", onTooltipPointer, true);
  document.addEventListener("pointermove", onTooltipPointer, { capture: true, passive: true });
  document.addEventListener("pointerout", (event) => {
    if (tooltipTarget && (!(event.relatedTarget instanceof Node) || !tooltipTarget.contains(event.relatedTarget))) {
      hideTooltip();
    }
  }, true);
  document.addEventListener("focusin", (event) => {
    if (!event.target.matches(":focus-visible")) return;
    const rect = event.target.getBoundingClientRect();
    showTooltip(event.target, { clientX: rect.left + rect.width / 2, clientY: rect.bottom });
  }, true);
  document.addEventListener("focusout", hideTooltip, true);
  document.addEventListener("pointerdown", () => { tooltipEl.hidden = true; }, true);
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") hideTooltip();
  }, true);
  window.addEventListener("scroll", hideTooltip, true);
  window.addEventListener("resize", hideTooltip);
  window.addEventListener("blur", hideTooltip);
  document.addEventListener("pjax:beforeReplace", hideTooltip);
  document.addEventListener("pjax:end", hideTooltip);

  // Компактная пагинация: стрелки и инпут номера страницы (навигация как в поиске).
  function navigateGridPage(page) {
    const pager = document.querySelector("[data-grid-pager]");
    if (!pager) return;
    const pageCount = Number(pager.dataset.pageCount) || 1;
    const target = Math.min(Math.max(1, Math.round(page) || 1), pageCount);
    const url = new URL(window.location.href);
    url.searchParams.set("page", String(target));
    if (typeof window.KiberOneNavigate === "function") {
      window.KiberOneNavigate(url.toString());
    } else {
      window.location.href = url.toString();
    }
  }

  document.addEventListener("click", (event) => {
    const step = event.target.closest?.("[data-grid-pager-step]");
    if (!step || step.disabled) return;
    const pager = step.closest("[data-grid-pager]");
    navigateGridPage((Number(pager.dataset.page) || 1) + Number(step.dataset.gridPagerStep));
  });

  document.addEventListener("change", (event) => {
    const input = event.target.closest?.("[data-grid-pager-input]");
    if (input) navigateGridPage(Number(input.value));
  });

  document.addEventListener("keydown", (event) => {
    if (event.key !== "Enter") return;
    const input = event.target.closest?.("[data-grid-pager-input]");
    if (input) navigateGridPage(Number(input.value));
  });

  // Реактивный поиск: ввод в общий поиск и фильтры колонок с дебаунсом
  // улетает в pjax; после замены контента восстанавливаем фокус и каретку.
  let gridSearchTimer = 0;
  let gridSearchFocus = null;

  const isGridSearchControl = (control) =>
    Boolean(control?.matches?.(
      "#searchInput, .crud-index .grid-view .table thead tr.admin-grid-filter-row input, .crud-index .grid-view .table thead tr.admin-grid-filter-row select",
    ));

  function gridSearchFocusSelector(control) {
    if (control.id === "searchInput") return "#searchInput";
    const name = control.getAttribute("name") || "";
    return name ? `${control.tagName.toLowerCase()}[name="${name}"]` : null;
  }

  function runGridSearch(control) {
    const url = new URL(window.location.href);
    if (control.id === "searchInput") {
      const value = String(control.value).trim();
      if (value) url.searchParams.set("search", value);
      else url.searchParams.delete("search");
    } else {
      const name = control.getAttribute("name") || "";
      if (!name) return;
      const value = String(control.value).trim();
      if (value) url.searchParams.set(name, value);
      else url.searchParams.delete(name);
    }
    url.searchParams.set("page", "1");
    gridSearchFocus = gridSearchFocusSelector(control);
    if (typeof window.KiberOneNavigate === "function") {
      window.KiberOneNavigate(url.toString());
    } else {
      window.location.href = url.toString();
    }
  }

  function scheduleGridSearch(control) {
    window.clearTimeout(gridSearchTimer);
    gridSearchTimer = window.setTimeout(() => runGridSearch(control), 500);
  }

  document.addEventListener("input", (event) => {
    if (!isGridSearchControl(event.target)) return;
    scheduleGridSearch(event.target);
  });

  document.addEventListener("change", (event) => {
    if (!isGridSearchControl(event.target) || event.target.tagName !== "SELECT") return;
    window.clearTimeout(gridSearchTimer);
    runGridSearch(event.target);
  });

  document.addEventListener("keydown", (event) => {
    if (event.key !== "Enter") return;
    const control = event.target;
    if (!isGridSearchControl(control) || control.tagName === "SELECT") return;
    event.preventDefault();
    window.clearTimeout(gridSearchTimer);
    runGridSearch(control);
  });

  document.addEventListener("pjax:end", () => {
    if (!gridSearchFocus) return;
    const selector = gridSearchFocus;
    gridSearchFocus = null;
    const el = document.querySelector(selector);
    if (!el) return;
    el.focus();
    try {
      el.setSelectionRange(el.value.length, el.value.length);
    } catch (e) {
      /* у select нет текстовой каретки */
    }
  });

  // Крестик очистки поиска: свой SVG, виден при непустом значении.
  function syncSearchClearBtn() {
    const input = document.getElementById("searchInput");
    const button = document.getElementById("searchClearBtn");
    if (input && button) button.hidden = !String(input.value).trim();
  }

  document.addEventListener("input", (event) => {
    if (event.target.id === "searchInput") syncSearchClearBtn();
  });

  document.addEventListener("click", (event) => {
    const button = event.target.closest?.("#searchClearBtn");
    if (!button) return;
    const input = document.getElementById("searchInput");
    if (!input) return;
    input.value = "";
    syncSearchClearBtn();
    input.focus();
    window.clearTimeout(gridSearchTimer);
    runGridSearch(input);
  });

  document.addEventListener("pjax:end", syncSearchClearBtn);
  document.addEventListener("DOMContentLoaded", syncSearchClearBtn);

  // Горизонтальный скролл списка: класс .is-scroll-x включает правую
  // границу закреплённой колонки # только во время прокрутки — в покое
  // линия и так рисуется левой границей следующей колонки, без двойника.
  function syncTableScrollEdges() {
    document.querySelectorAll(".table__overflow").forEach((overflow) => {
      overflow.classList.toggle("is-scroll-x", overflow.scrollLeft > 0);
    });
  }

  document.addEventListener("scroll", syncTableScrollEdges, true);
  document.addEventListener("pjax:end", syncTableScrollEdges);
  document.addEventListener("DOMContentLoaded", syncTableScrollEdges);

  // Ошибки pjax: пузырёк с абсолютным позиционированием поверх списка,
  // раскладку контента не сдвигает; исчезает сам или по клику.
  let pjaxErrorBubbleTimer = 0;

  function showPjaxErrorBubble(message) {
    const anchor = document.querySelector(".crud-index") || document.body;
    let bubble = anchor.querySelector(".pjax-error-bubble");
    if (!bubble) {
      bubble = document.createElement("div");
      bubble.className = "pjax-error-bubble";
      bubble.setAttribute("role", "alert");
      bubble.addEventListener("click", () => bubble.remove());
      anchor.appendChild(bubble);
    }
    bubble.textContent = message;
    bubble.hidden = false;
    window.clearTimeout(pjaxErrorBubbleTimer);
    pjaxErrorBubbleTimer = window.setTimeout(() => bubble.remove(), 6000);
  }

  document.addEventListener("pjax:start", () => {
    document.querySelectorAll(".pjax-error-bubble").forEach((el) => el.remove());
  });

  document.addEventListener("pjax:error", () => {
    showPjaxErrorBubble("Не удалось загрузить данные. Проверьте соединение и повторите запрос.");
  });

  document.addEventListener("pjax:timeout", () => {
    showPjaxErrorBubble("Сервер не ответил вовремя. Повторите попытку.");
  });
  // Safely initialize DOM elements and event listeners once parsed
  document.addEventListener("DOMContentLoaded", function () {
    const dialog = document.getElementById("kiberAdminDialog");
    const dialogQueue = [];
    let activeDialog = null;
    if (dialog) {
      const title = document.getElementById("kiberAdminDialogTitle");
      const messageEl = document.getElementById("kiberAdminDialogMessage");
      const cancelButton = dialog.querySelector(".kiber-admin-dialog__cancel");
      const confirmButton = dialog.querySelector(".kiber-admin-dialog__confirm");
      function showNextDialog() {
        if (activeDialog || !dialogQueue.length) return;
        activeDialog = dialogQueue.shift();
        const { message, options } = activeDialog;
        title.textContent = options.title || "Подтверждение";
        messageEl.textContent = String(message || "Вы уверены?");
        cancelButton.hidden = options.showCancel === false;
        confirmButton.textContent = options.confirmText || "Подтвердить";
        dialog.returnValue = "";
        dialog.showModal();
        (cancelButton.hidden ? confirmButton : cancelButton).focus();
      }
      window.KiberOneConfirm = (message, options = {}) =>
        new Promise((resolve) => {
          dialogQueue.push({ message, options, resolve });
          showNextDialog();
        });
      dialog.addEventListener("close", () => {
        const item = activeDialog;
        activeDialog = null;
        item?.resolve(dialog.returnValue === "confirm");
        showNextDialog();
      });
      let pointerOnBackdrop = false;
      function outsideCard(event) {
        const rect = dialog.getBoundingClientRect();
        return event.clientX < rect.left || event.clientX > rect.right ||
          event.clientY < rect.top || event.clientY > rect.bottom;
      }
      dialog.addEventListener("pointerdown", (event) => {
        pointerOnBackdrop = event.target === dialog && outsideCard(event);
      });
      dialog.addEventListener("click", (event) => {
        if (pointerOnBackdrop && event.target === dialog && outsideCard(event)) dialog.close("cancel");
        pointerOnBackdrop = false;
      });
      if (window.yii) {
        window.yii.confirm = (message, ok, cancel) => {
          window.KiberOneConfirm(message).then((accepted) => {
            if (accepted) ok?.();
            else cancel?.();
          });
        };
      }
    }

    // ------------------ STICKY PAGINATION HORIZONTAL DRIFT FIX ------------------
    function fixPaginationDrift() {
      $(".table__overflow .pagination").each(function () {
        var $pag = $(this);
        var $overflow = $pag.closest(".table__overflow");
        if ($overflow.length) {
          $pag.insertAfter($overflow);
        }
      });
    }

    function truncateTableCells() {
      $(".table tbody td").each(function () {
        var $td = $(this);
        if (
          $td.find("a, button, input, svg").length > 0 ||
          $td.hasClass("action-column") ||
          $td.index() === 0
        ) {
          return;
        }
        if ($td.children(".cell-wrapper").length === 0) {
          var html = $td.html();
          if (html) {
            var text = $td.text().trim();
            if (
              text.length > 25 ||
              html.indexOf("<br") !== -1 ||
              html.indexOf("\n") !== -1
            ) {
              if (html.indexOf("<br") !== -1) {
                var segments = html.split(/<br\s*\/?>/i);
                var newHtml = segments
                  .map(function (seg) {
                    var trimmed = seg.trim();
                    if (!trimmed) return "";
                    return "<span>" + trimmed + "</span>";
                  })
                  .filter(Boolean)
                  .join("<br>");
                $td.html('<div class="cell-wrapper">' + newHtml + "</div>");
              } else {
                $td.html('<div class="cell-wrapper">' + html + "</div>");
              }
            }
          }
        }
      });
    }

    function decorateGridFilters() {
      $(".grid-view .filters").addClass("admin-grid-filter-row");
      $(".grid-view .filters td").addClass("admin-grid-filter-cell");
      $(".grid-view .filters input").addClass("admin-grid-filter-input");
      $(".grid-view .filters select").addClass("admin-grid-filter-select");
      $('.grid-view .filters input[type="text"], .grid-view .filters input[type="number"]').each(function () {
        var $input = $(this);
        var $cell = $input.closest("td");
        if (!$input.attr("placeholder")) {
          var cellIndex = $cell.index();
          var title = $cell
            .closest("table")
            .find("thead tr")
            .not(".filters")
            .first()
            .children()
            .eq(cellIndex)
            .text()
            .trim();
          $input.attr("placeholder", title ? "Поиск: " + title : "Поиск...");
        }
        $cell.attr("data-filter-stub", $input.attr("placeholder"));
        $cell.attr("data-tooltip", $input.attr("placeholder"));
      });
      $(".grid-view .filters select").each(function () {
        var $input = $(this);
        var stub = $input.find("option:selected").text().trim() || "Фильтр";
        $input.closest("td").attr("data-filter-stub", stub).attr("data-tooltip", stub);
      });
    }

    // Заглушки фильтров: клик раскрывает инпут за заглушкой, пустой фокус прячет обратно.
    document.addEventListener("click", (event) => {
      const cell = event.target.closest?.(".admin-grid-filter-cell");
      if (!cell) return;
      cell.classList.add("is-open");
      cell.querySelector(".admin-grid-filter-input, .admin-grid-filter-select")?.focus();
    });

    document.addEventListener("focusout", (event) => {
      const control = event.target;
      if (!control.matches?.(".admin-grid-filter-input, .admin-grid-filter-select")) return;
      const cell = control.closest(".admin-grid-filter-cell");
      if (cell && !String(control.value).trim()) cell.classList.remove("is-open");
    });

    const content = document.getElementById("admin-content");
    const navigationOptions = {
      container: "#admin-content",
      scrollTo: false,
      timeout: 15000,
      cache: false,
    };
    window.KiberOneNavigate = (url) => {
      if ($.support.pjax && content && !document.body.classList.contains("login")) {
        $.pjax({ ...navigationOptions, url });
      } else {
        window.location.href = url;
      }
    };

    function initializePage() {
      renderAdminSettings();
      fixPaginationDrift();
      truncateTableCells();
      decorateGridFilters();
      window.KiberOneDecorateCheckboxes?.();
      initializeContentActions();
    }

    if ($.support.pjax && content && !document.body.classList.contains("login")) {
      $.pjax.defaults.maxCacheLength = 0;
      const links = 'a[data-section-id], a.brand-header, a.user-card, a.settings-drawer-link, ' +
        '#admin-content a[href]:not([data-method]):not([data-confirm]):not([target]):not([download]):not([data-fancybox]):not([data-pjax="0"]):not([href^="#"])';
      $(document).pjax(links, "#admin-content", navigationOptions);
      $(document).on("submit", '#admin-content form[method="get"]:not([target]):not([data-pjax="0"])', function (event) {
        if (!event.isDefaultPrevented()) $.pjax.submit(event, "#admin-content", navigationOptions);
      });
      $(document).on("pjax:click", links, function (event) {
        if (this.origin !== window.location.origin) event.preventDefault();
      });
      $(content).on("pjax:beforeReplace", function () {
        $(content).find(".grid-view[id]").each(function () {
          if ($.fn.yiiGridView && $(this).yiiGridView("data")) {
            $(this).yiiGridView("destroy");
          }
        });
        $(content).find("form").each(function () {
          if ($(this).data("yiiActiveForm")) $(this).yiiActiveForm("destroy");
        });
        $(content).off("change.adminGrid");
      });
      $(content).on("pjax:end", function () {
        const section = content.querySelector("[data-admin-section]")?.dataset.adminSection;
        const countData = content.querySelector("[data-menu-counts]");
        const counts = countData ? JSON.parse(countData.dataset.menuCounts) : {};
        document.querySelectorAll("a[data-section-id]").forEach((link) => {
          const active = link.dataset.sectionId === section;
          link.classList.toggle("active", active);
          if (active) link.setAttribute("aria-current", "page");
          else link.removeAttribute("aria-current");
          const count = counts[link.dataset.sectionId];
          if (count === undefined) return;
          let badge = link.querySelector(".menu-badge");
          link.classList.toggle("has-badge", count > 0);
          if (count > 0) {
            if (!badge) {
              badge = document.createElement("span");
              badge.className = "menu-badge";
              link.appendChild(badge);
            }
            badge.textContent = String(count);
          } else {
            badge?.remove();
          }
        });
        window.KiberOneCloseSidebarDrawer?.();
        if (settingsDrawer?.classList.contains("is-open")) settingsDrawerClose?.click();
        content.scrollTop = 0;
        initializePage();
      });
    }

    // ------------------ SETTINGS DRAWER LOGIC ------------------
    const settingsToggles = document.querySelectorAll(".js-settings-toggle");
    const settingsDrawer = document.getElementById("settingsDrawer");
    const settingsDrawerClose = document.getElementById("settingsDrawerClose");
    const settingsDrawerBackdrop = document.getElementById(
      "settingsDrawerBackdrop",
    );

    if (settingsDrawer) {
      // Open Drawer safely
      settingsToggles.forEach((toggle) => {
        toggle.addEventListener("click", function (e) {
          e.preventDefault();
          settingsDrawer.style.display = "block";
          // Trigger reflow to animate
          settingsDrawer.offsetHeight;
          settingsDrawer.classList.add("is-open");
          window.KiberOneCloseSidebarDrawer?.();
        });
      });

      // Close Drawer safely
      function closeDrawer() {
        settingsDrawer.classList.remove("is-open");
        setTimeout(() => {
          if (!settingsDrawer.classList.contains("is-open")) {
            settingsDrawer.style.display = "none";
          }
        }, 300);
      }

      if (settingsDrawerClose)
        settingsDrawerClose.addEventListener("click", closeDrawer);
      if (settingsDrawerBackdrop)
        settingsDrawerBackdrop.addEventListener("click", closeDrawer);
    }

    // Confirmation and submit lock for destructive / migration forms
    function initializeContentActions() {
      document.querySelectorAll("form.js-confirm-submit:not([data-admin-bound])").forEach(function (form) {
        form.dataset.adminBound = "true";
        let confirmed = false;
        let submitting = false;
        let waiting = false;
        form.addEventListener("submit", async function (event) {
          if (submitting) {
            event.preventDefault();
            return;
          }
          if (confirmed) {
            submitting = true;
            const submitButton = event.submitter || form.querySelector('button[type="submit"]');
            if (submitButton) {
              setTimeout(() => {
                submitButton.disabled = true;
                submitButton.textContent = "Выполняется...";
              }, 0);
            }
            return;
          }
          event.preventDefault();
          if (waiting) return;
          waiting = true;
          const submitter = event.submitter;
          const accepted = await window.KiberOneConfirm(form.getAttribute("data-confirm") || "Вы уверены?");
          waiting = false;
          if (!accepted) return;
          confirmed = true;
          if (submitter) form.requestSubmit(submitter);
          else form.requestSubmit();
          confirmed = false;
        });
      });

      // Copy-to-clipboard buttons for generated student login links
      document.querySelectorAll(".login-link-copy-btn:not([data-admin-bound])").forEach(function (button) {
        button.dataset.adminBound = "true";
        button.addEventListener("click", async function () {
          const selector = button.getAttribute("data-copy-target") || "";
          const target = selector ? document.querySelector(selector) : null;
          if (!target) {
            return;
          }
          const text = target.value || target.textContent || "";
          try {
            if (navigator.clipboard && window.isSecureContext) {
              await navigator.clipboard.writeText(text);
            } else {
              target.select();
              document.execCommand("copy");
            }
            const originalText = button.textContent;
            button.textContent = "Скопировано";
            window.KiberOneToast?.("Ссылка скопирована");
            setTimeout(function () {
              button.textContent = originalText;
            }, 1800);
          } catch (error) {
            target.select();
          }
        });
      });
    }

    initializePage();

    function closeSelect(container) {
      container.removeClass("is-open");
      container.find(".js-custom-select-trigger").attr("aria-expanded", "false").removeAttr("aria-activedescendant");
      container.find(".custom-select-option").removeClass("is-highlighted");
    }

    function highlightOption(container, index) {
      const options = container.find(".custom-select-option");
      const clampedIndex = Math.max(0, Math.min(options.length - 1, index));
      const option = options.eq(clampedIndex);
      options.removeClass("is-highlighted");
      option.addClass("is-highlighted");
      container.find(".js-custom-select-trigger").attr("aria-activedescendant", option.attr("id"));
      option.get(0)?.scrollIntoView({ block: "nearest" });
    }

    function openSelect(container) {
      $(".custom-select-container").not(container).each(function () {
        closeSelect($(this));
      });
      container.addClass("is-open");
      container.find(".js-custom-select-trigger").attr("aria-expanded", "true");
      highlightOption(container, container.find(".custom-select-option.is-selected").index());
    }

    function chooseOption(option) {
      if (!option.length) return;
      const container = option.closest(".custom-select-container");
      const trigger = container.find(".js-custom-select-trigger");
      const hiddenSelect = container.find("select");

      trigger.find("span").text(option.text().trim());
      container.find(".custom-select-option").removeClass("is-selected").attr("aria-selected", "false");
      option.addClass("is-selected").attr("aria-selected", "true");
      closeSelect(container);
      if (hiddenSelect.val() !== option.attr("data-value")) {
        hiddenSelect.val(option.attr("data-value")).trigger("change");
      }
    }

    $(document).on("click", ".js-custom-select-trigger", function (event) {
      event.stopPropagation();
      const container = $(this).closest(".custom-select-container");
      if (container.hasClass("is-open")) closeSelect(container);
      else openSelect(container);
    });

    $(document).on("focusin", ".js-custom-select-trigger", function () {
      if (this.matches(":focus-visible")) openSelect($(this).closest(".custom-select-container"));
    });

    $(document).on("keydown", ".js-custom-select-trigger", function (event) {
      const container = $(this).closest(".custom-select-container");
      const open = container.hasClass("is-open");
      const index = container.find(".custom-select-option.is-highlighted").index();

      if (["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) {
        event.preventDefault();
        if (!open) openSelect(container);
        else if (event.key === "Home") highlightOption(container, 0);
        else if (event.key === "End") highlightOption(container, container.find(".custom-select-option").length - 1);
        else highlightOption(container, index + (event.key === "ArrowDown" ? 1 : -1));
      } else if (event.key === "Enter" || event.key === " ") {
        event.preventDefault();
        if (open) chooseOption(container.find(".custom-select-option.is-highlighted"));
        else openSelect(container);
      } else if (event.key === "Escape" || event.key === "Tab") {
        closeSelect(container);
        if (event.key === "Escape") event.preventDefault();
      }
    });

    $(document).on("click", ".custom-select-option", function (event) {
      event.stopPropagation();
      chooseOption($(this));
    });

    $(document).on("click", function () {
      $(".custom-select-container").each(function () {
        closeSelect($(this));
      });
    });
  });
})();
