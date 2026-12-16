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
          console.warn("Failed to sync settings to database:", data.message);
        }
      })
      .catch((err) => {
        console.error("Error syncing settings to database:", err);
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
      light: "#2260ff",
      dark: "#1b253f",
      darkPurple: "#9c1f49",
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
      form.addEventListener("submit", function (event) {
        const message = form.getAttribute("data-confirm") || "Вы уверены?";
        if (!window.confirm(message)) {
          event.preventDefault();
          return;
        }
        const submitButton = form.querySelector('button[type="submit"]');
        if (submitButton) {
          if (!submitButton.dataset.originalText) {
            submitButton.dataset.originalText = submitButton.textContent;
          }
          submitButton.disabled = true;
          submitButton.textContent = "Выполняется...";
        }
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
          setTimeout(function () {
            button.textContent = originalText;
          }, 1800);
        } catch (error) {
          target.select();
        }
      });
    });

    // ------------------ PREMIUM DYNAMIC CUSTOM SELECT COMPONENT ------------------
    $(document).on("click", ".js-custom-select-trigger", function (e) {
      e.stopPropagation();
      const container = $(this).closest(".custom-select-container");

      // Hide all other dropdowns
      $(".custom-select-container").not(container).removeClass("is-open");

      // Toggle current dropdown
      container.toggleClass("is-open");
    });

    $(document).on("click", function () {
      $(".custom-select-container").removeClass("is-open");
    });

    $(document).on("click", ".custom-select-option", function () {
      const container = $(this).closest(".custom-select-container");
      const trigger = container.find(".js-custom-select-trigger");
      const val = $(this).data("value");
      const text = $(this).text().trim();
      const selectId = container.data("select-id");
      const hiddenSelect = $("#" + selectId);

      trigger.find("span").text(text);
      container.find(".custom-select-option").removeClass("is-selected");
      $(this).addClass("is-selected");

      container.removeClass("is-open");

      if (hiddenSelect.length) {
        hiddenSelect.val(val).trigger("change");
      }
    });
  });
})();
