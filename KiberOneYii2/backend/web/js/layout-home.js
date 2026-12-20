(function () {
  const menuToggle = document.getElementById("menuToggle");
  const menuBody = document.querySelector(".mobile__body");
  const btnText = document.getElementById("btnText");

  if (menuToggle && menuBody && btnText) {
    menuToggle.addEventListener("click", function () {
      const willOpen = !menuBody.classList.contains("active");
      btnText.textContent = willOpen ? "Закрыть меню" : "Открыть меню";
      menuBody.classList.toggle("active");
      menuToggle.classList.toggle("active");
      menuToggle.setAttribute("aria-expanded", String(willOpen));
    });
  }

  const themeKey = "kiberone-admin-theme";
  const allowed = ["light", "dark", "darkPurple"];

  function saveSettingsToDb(settings) {
    const csrfToken = document
      .querySelector('meta[name="csrf-token"]')
      ?.getAttribute("content");
    if (!csrfToken) return;

    const saveUrl = window.KiberOneSaveSettingsUrl || "/pages/save-settings";

    fetch(saveUrl, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": csrfToken,
      },
      body: JSON.stringify(settings),
    })
      .then((res) => res.json())
      .then((data) => {
        if (data.status !== "success") {
          window.KiberOneToast?.("Не удалось сохранить настройки", "error");
        } else {
          window.KiberOneToast?.("Настройки сохранены");
        }
      })
      .catch(() => {
        window.KiberOneToast?.("Не удалось сохранить настройки", "error");
      });
  }

  function applyTheme(theme, isUserAction = false) {
    const nextTheme = allowed.includes(theme) ? theme : "light";
    document.documentElement.setAttribute("data-theme", nextTheme);
    localStorage.setItem(themeKey, nextTheme);

    // Safely query chips in the DOM (both at start and during theme change)
    const chips = document.querySelectorAll("[data-theme-target]");
    chips.forEach((chip) => {
      const active = chip.dataset.themeTarget === nextTheme;
      chip.classList.toggle("is-active", active);
      chip.setAttribute("aria-pressed", active ? "true" : "false");
    });

    const colorByTheme = {
      light: "#172a46",
      dark: "#172234",
      darkPurple: "#48213b",
    };
    const themeColorMeta = document.querySelector('meta[name="theme-color"]');
    if (themeColorMeta) {
      themeColorMeta.setAttribute(
        "content",
        colorByTheme[nextTheme] || colorByTheme.light,
      );
    }

    if (isUserAction) {
      saveSettingsToDb({ theme: nextTheme });
    }
  }
  window.applyTheme = applyTheme;

  // Apply the theme instantly to prevent Flash of Unstyled Content (FOUC)
  const savedTheme = localStorage.getItem(themeKey);
  applyTheme(
    allowed.includes(savedTheme)
      ? savedTheme
      : document.documentElement.getAttribute("data-theme"),
    false,
  );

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
      $(
        '.grid-view .filters input[type="text"], .grid-view .filters input[type="number"]',
      ).each(function () {
        var $input = $(this);
        if ($input.attr("placeholder")) {
          return;
        }

        var $cell = $input.closest("td");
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
      });
    }

    fixPaginationDrift();
    truncateTableCells();
    decorateGridFilters();
    $(document).on("pjax:complete pjax:end", function () {
      fixPaginationDrift();
      truncateTableCells();
      decorateGridFilters();
    });

    // Bind click handlers to theme chips
    const chips = document.querySelectorAll("[data-theme-target]");
    chips.forEach((chip) => {
      chip.addEventListener("click", () =>
        applyTheme(chip.dataset.themeTarget, true),
      );
    });

    // Synchronize chips state on startup
    const currentTheme =
      localStorage.getItem(themeKey) ||
      document.documentElement.getAttribute("data-theme") ||
      "light";
    chips.forEach((chip) => {
      const active = chip.dataset.themeTarget === currentTheme;
      chip.classList.toggle("is-active", active);
      chip.setAttribute("aria-pressed", active ? "true" : "false");
    });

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

    // Sidebar Collapse setting toggle
    const settingCollapseSidebar = document.getElementById(
      "settingCollapseSidebar",
    );
    const collapsedKey = "kiberone-admin-sidebar-collapsed";

    if (settingCollapseSidebar) {
      settingCollapseSidebar.checked =
        localStorage.getItem(collapsedKey) === "true";
      settingCollapseSidebar.addEventListener("change", function () {
        const checked = settingCollapseSidebar.checked;
        localStorage.setItem(collapsedKey, checked);
        document.documentElement.classList.toggle("sidebar-collapsed", checked);
        saveSettingsToDb({ sidebarCollapsed: checked });
      });
    }

    // Hide Logo setting toggle
    const settingShowLogo = document.getElementById("settingShowLogo");
    const hideLogoKey = "kiberone-admin-hide-logo";

    if (settingShowLogo) {
      settingShowLogo.checked = localStorage.getItem(hideLogoKey) !== "true";
      settingShowLogo.addEventListener("change", function () {
        const hide = !settingShowLogo.checked;
        localStorage.setItem(hideLogoKey, hide);
        document.documentElement.classList.toggle("hide-logo", hide);
        saveSettingsToDb({ hideLogo: hide });
      });
    }

    // Hide Profile setting toggle
    const settingShowProfile = document.getElementById("settingShowProfile");
    const hideProfileKey = "kiberone-admin-hide-profile";

    if (settingShowProfile) {
      settingShowProfile.checked =
        localStorage.getItem(hideProfileKey) !== "true";
      settingShowProfile.addEventListener("change", function () {
        const hide = !settingShowProfile.checked;
        localStorage.setItem(hideProfileKey, hide);
        document.documentElement.classList.toggle("hide-profile", hide);
        saveSettingsToDb({ hideProfile: hide });
      });
    }

    // Disable Animations setting toggle
    const settingEnableAnimations = document.getElementById(
      "settingEnableAnimations",
    );
    const disableAnimationsKey = "kiberone-admin-animations-disabled";

    if (settingEnableAnimations) {
      settingEnableAnimations.checked =
        localStorage.getItem(disableAnimationsKey) !== "true";
      settingEnableAnimations.addEventListener("change", function () {
        const disable = !settingEnableAnimations.checked;
        localStorage.setItem(disableAnimationsKey, disable);
        document.documentElement.classList.toggle(
          "animations-disabled",
          disable,
        );
        saveSettingsToDb({ enableAnimations: !disable });
      });
    }

    // Confirmation and submit lock for destructive / migration forms
    document.querySelectorAll("form.js-confirm-submit").forEach(function (form) {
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
    document.querySelectorAll(".login-link-copy-btn").forEach(function (button) {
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
