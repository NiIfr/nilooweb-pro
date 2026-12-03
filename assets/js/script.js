/* ═══════════════════════════════════════════════════════════════
   Niloo Web Pro — Unified Theme JavaScript (Zero dependencies)
   Combines new design interactions + WordPress LMS/Panel/Blog UX
   ═══════════════════════════════════════════════════════════════ */
(function () {
  "use strict";

  var d = document;
  var reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  function toEnDigits(s) {
    return String(s)
      .replace(/[۰-۹]/g, function (c) { return String("۰۱۲۳۴۵۶۷۸۹".indexOf(c)); })
      .replace(/[٠-٩]/g, function (c) { return String("٠١٢٣٤٥٦٧٨٩".indexOf(c)); });
  }
  function isEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v); }
  function isPhone(v) { return /^09\d{9}$/.test(toEnDigits(v).replace(/\s/g, "")); }

  /* ---------- Toast (bottom-center, ~4s) ---------- */
  var toastTimer = null;
  window.toast = function (msg, type) {
    var box = d.getElementById("toast");
    if (!box) {
      box = d.createElement("div");
      box.id = "toast";
      box.className = "toast";
      box.setAttribute("role", "status");
      d.body.appendChild(box);
    }
    box.textContent = "";
    var dot = d.createElement("span");
    dot.className = "toast-dot " + (type === "error" ? "toast-dot-error" : "toast-dot-ok");
    box.appendChild(dot);
    box.appendChild(d.createTextNode(msg));
    box.classList.add("is-show");
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { box.classList.remove("is-show"); }, 4000);
  };

  /* ---------- Fixed Header Scroll State ---------- */
  var header = d.getElementById("site-header");
  var siteChrome = d.getElementById("site-chrome");
  var chromeSpacer = d.getElementById("site-chrome-spacer");
  function syncChromeSpacer() {
    if (!siteChrome || !chromeSpacer) return;
    chromeSpacer.style.height = siteChrome.offsetHeight + "px";
  }
  if (header) {
    var onScroll = function () {
      header.classList.toggle("is-scrolled", window.scrollY > 12);
    };
    onScroll();
    syncChromeSpacer();
    window.addEventListener("scroll", onScroll, { passive: true });
    window.addEventListener("resize", syncChromeSpacer);
  }

  /* ---------- Header Search Toggle ---------- */
  var searchToggle = d.getElementById("searchToggle");
  var searchPanel = d.getElementById("searchPanel");
  var searchClose = d.getElementById("searchClose");
  if (searchToggle && searchPanel) {
    searchToggle.addEventListener("click", function () {
      var nextHidden = !searchPanel.hidden;
      searchPanel.hidden = nextHidden;
      searchToggle.setAttribute("aria-expanded", String(!nextHidden));
      if (!nextHidden) {
        var inp = searchPanel.querySelector("input");
        if (inp) inp.focus();
      }
      syncChromeSpacer();
    });
    if (searchClose) {
      searchClose.addEventListener("click", function () {
        searchPanel.hidden = true;
        searchToggle.setAttribute("aria-expanded", "false");
        searchToggle.focus();
        syncChromeSpacer();
      });
    }
    d.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && !searchPanel.hidden) {
        searchPanel.hidden = true;
        searchToggle.setAttribute("aria-expanded", "false");
      }
    });
  }

  /* ---------- Mobile Menu Sidebar (from the right) ---------- */
  var mobileBtn = d.getElementById("mobile-toggle");
  var mobileMenu = d.getElementById("mobile-menu");
  var mobileBackdrop = d.getElementById("mobile-backdrop");
  function setMobile(open) {
    if (!mobileMenu || !mobileBtn) return;
    mobileMenu.classList.toggle("is-open", open);
    if (mobileBackdrop) mobileBackdrop.classList.toggle("is-open", open);
    mobileBtn.setAttribute("aria-expanded", String(open));
    mobileBtn.setAttribute("aria-label", open ? "بستن منو" : "باز کردن منو");
    d.body.style.overflow = open ? "hidden" : "";
    var icOpen = mobileBtn.querySelector("[data-icon-open]");
    var icClose = mobileBtn.querySelector("[data-icon-close]");
    if (icOpen) icOpen.hidden = open;
    if (icClose) icClose.hidden = !open;
    if (open) {
      var closeBtn = mobileMenu.querySelector("[data-mobile-close]");
      if (closeBtn) closeBtn.focus();
    }
  }
  function closeMobile() { setMobile(false); }
  if (mobileBtn && mobileMenu) {
    mobileBtn.addEventListener("click", function () {
      setMobile(!mobileMenu.classList.contains("is-open"));
    });
    mobileMenu.addEventListener("click", function (e) {
      var accToggle = e.target.closest("[data-mobile-acc-toggle]");
      if (accToggle) {
        var acc = accToggle.closest("[data-mobile-acc]");
        var panel = acc ? acc.querySelector("[data-mobile-acc-panel]") : null;
        var open = accToggle.getAttribute("aria-expanded") !== "true";
        accToggle.setAttribute("aria-expanded", String(open));
        if (panel) panel.hidden = !open;
        return;
      }
      if (e.target.closest("a") || e.target.closest("[data-mobile-close]")) closeMobile();
    });
    if (mobileBackdrop) {
      mobileBackdrop.addEventListener("click", closeMobile);
    }
    d.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && mobileMenu.classList.contains("is-open")) {
        closeMobile();
        mobileBtn.focus();
      }
    });
  }

  /* ---------- Desktop Mega Menu (hover + click + keyboard) ---------- */
  var megaWrap = d.getElementById("mega-wrap");
  if (megaWrap) {
    var megaBtn = d.getElementById("mega-toggle");
    var megaPanel = d.getElementById("courses-mega");
    var megaTimer = null;
    function megaOpen() {
      if (!megaPanel || !megaBtn) return;
      if (megaTimer) { clearTimeout(megaTimer); megaTimer = null; }
      megaPanel.classList.add("is-open");
      megaBtn.setAttribute("aria-expanded", "true");
    }
    function megaScheduleClose(delay) {
      if (!megaPanel || !megaBtn) return;
      if (megaTimer) clearTimeout(megaTimer);
      megaTimer = setTimeout(function () {
        megaPanel.classList.remove("is-open");
        megaBtn.setAttribute("aria-expanded", "false");
      }, delay || 150);
    }
    megaWrap.addEventListener("mouseenter", megaOpen);
    megaWrap.addEventListener("mouseleave", function () { megaScheduleClose(150); });
    if (megaBtn && megaPanel) {
      megaBtn.addEventListener("click", function () {
        var open = megaPanel.classList.toggle("is-open");
        megaBtn.setAttribute("aria-expanded", String(open));
      });
      megaBtn.addEventListener("keydown", function (e) {
        if (e.key === "ArrowDown") { e.preventDefault(); megaOpen(); }
      });
      d.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && megaPanel.classList.contains("is-open")) {
          megaPanel.classList.remove("is-open");
          megaBtn.setAttribute("aria-expanded", "false");
          megaBtn.focus();
        }
      });
      d.addEventListener("click", function (e) {
        if (!megaWrap.contains(e.target)) {
          megaPanel.classList.remove("is-open");
          megaBtn.setAttribute("aria-expanded", "false");
        }
      });
      megaPanel.addEventListener("mouseenter", megaOpen);
      megaPanel.addEventListener("mouseleave", function () { megaScheduleClose(150); });
    }
  }

  /* ---------- ARIA Tabs (RTL-aware) ---------- */
  d.querySelectorAll("[data-tabs]").forEach(function (root) {
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
    var panels = tabs.map(function (t) { return d.getElementById(t.getAttribute("aria-controls")); });

    function select(i, focus) {
      tabs.forEach(function (t, j) {
        var on = i === j;
        t.setAttribute("aria-selected", String(on));
        t.tabIndex = on ? 0 : -1;
        if (t.dataset.activeClass && t.dataset.inactiveClass) {
          var add = (on ? t.dataset.activeClass : t.dataset.inactiveClass).split(" ").filter(Boolean);
          var rem = (on ? t.dataset.inactiveClass : t.dataset.activeClass).split(" ").filter(Boolean);
          rem.forEach(function (c) { t.classList.remove(c); });
          add.forEach(function (c) { t.classList.add(c); });
        }
        if (panels[j]) {
          panels[j].hidden = !on;
          if (on && !reduceMotion) {
            panels[j].classList.remove("tabpanel-anim");
            void panels[j].offsetWidth;
            panels[j].classList.add("tabpanel-anim");
          }
        }
      });
      if (focus && tabs[i]) tabs[i].focus();
    }

    tabs.forEach(function (t, i) {
      t.addEventListener("click", function () { select(i, false); });
      t.addEventListener("keydown", function (e) {
        var next = null;
        if (e.key === "ArrowLeft") next = (i + 1) % tabs.length;
        else if (e.key === "ArrowRight") next = (i - 1 + tabs.length) % tabs.length;
        else if (e.key === "Home") next = 0;
        else if (e.key === "End") next = tabs.length - 1;
        if (next !== null) { e.preventDefault(); select(next, true); }
      });
    });
  });

  /* ---------- Interactive Course Guide (courses archive) ---------- */
  d.querySelectorAll("[data-course-guide]").forEach(function (guide) {
    var buttons = Array.prototype.slice.call(guide.querySelectorAll("[data-guide-target]"));
    var cards = Array.prototype.slice.call(guide.querySelectorAll("[data-guide-card]"));
    buttons.forEach(function (btn) {
      btn.addEventListener("click", function () {
        var target = btn.getAttribute("data-guide-target");
        buttons.forEach(function (b) {
          var active = b === btn;
          b.setAttribute("aria-pressed", String(active));
          b.classList.toggle("bg-violet-400", active);
          b.classList.toggle("text-ink-950", active);
          b.classList.toggle("border-violet-400", active);
          b.classList.toggle("border-ink-600", !active);
          b.classList.toggle("text-cream", !active);
        });
        cards.forEach(function (card) {
          var match = card.getAttribute("data-guide-card") === target;
          card.hidden = !match;
        });
      });
    });
  });

  /* ---------- Interactive Courses Filter (category + level) ---------- */
  var catalogRoot = d.querySelector("[data-courses-catalog]");
  if (catalogRoot) {
    var activeCat = "all";
    var activeLevel = "all";
    var catBtns = Array.prototype.slice.call(catalogRoot.querySelectorAll("[data-filter-cat]"));
    var levelBtns = Array.prototype.slice.call(catalogRoot.querySelectorAll("[data-filter-level]"));
    var courseCards = Array.prototype.slice.call(catalogRoot.querySelectorAll("[data-course-card]"));
    var countEl = catalogRoot.querySelector("[data-course-count]");
    var emptyEl = catalogRoot.querySelector("[data-course-empty]");

    function toFaDigits(n) {
      return String(n).replace(/\d/g, function (dgt) { return "۰۱۲۳۴۵۶۷۸۹"[Number(dgt)]; });
    }

    function applyFilter() {
      var shown = 0;
      courseCards.forEach(function (card) {
        var cats = (card.getAttribute("data-cats") || "").split(",").filter(Boolean);
        var lvl = (card.getAttribute("data-level") || "").trim();
        var isFree = card.getAttribute("data-free") === "1";
        var catMatch = activeCat === "all"
          || (activeCat === "free" && isFree)
          || cats.indexOf(activeCat) !== -1;
        var levelMatch = activeLevel === "all" || lvl === activeLevel;
        var ok = catMatch && levelMatch;
        card.hidden = !ok;
        if (ok) shown++;
      });
      if (countEl) {
        countEl.textContent = toFaDigits(shown) + " دوره نمایش داده شده";
      }
      if (emptyEl) {
        emptyEl.hidden = shown > 0;
      }
    }

    catBtns.forEach(function (btn) {
      btn.addEventListener("click", function () {
        activeCat = btn.getAttribute("data-filter-cat") || "all";
        catBtns.forEach(function (b) {
          var on = b === btn;
          b.setAttribute("aria-pressed", String(on));
          b.classList.toggle("bg-ink-900", on);
          b.classList.toggle("text-cream", on);
          b.classList.toggle("bg-sand", !on);
          b.classList.toggle("text-foreground/70", !on);
        });
        applyFilter();
      });
    });

    levelBtns.forEach(function (btn) {
      btn.addEventListener("click", function () {
        activeLevel = btn.getAttribute("data-filter-level") || "all";
        levelBtns.forEach(function (b) {
          var on = b === btn;
          b.setAttribute("aria-pressed", String(on));
          b.classList.toggle("bg-violet-400", on);
          b.classList.toggle("text-ink-950", on);
          b.classList.toggle("bg-sand", !on);
          b.classList.toggle("text-foreground/70", !on);
        });
        applyFilter();
      });
    });
  }

  /* ---------- Accordions ---------- */
  d.querySelectorAll(".acc-toggle").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var item = btn.closest(".acc");
      if (!item) return;
      var open = item.classList.toggle("is-open");
      btn.setAttribute("aria-expanded", String(open));
    });
  });

  /* ---------- Scroll Reveal ---------- */
  var revealEls = d.querySelectorAll(".reveal");
  if (reduceMotion || !("IntersectionObserver" in window)) {
    revealEls.forEach(function (el) { el.classList.add("is-in"); });
  } else {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) {
          en.target.classList.add("is-in");
          io.unobserve(en.target);
        }
      });
    }, { rootMargin: "-40px 0px", threshold: 0.04 });
    revealEls.forEach(function (el) { io.observe(el); });
  }

  /* ---------- Inline Persian Form Validation (non-blocking for valid WP forms) ---------- */
  var MESSAGES = {
    required: "این فیلد الزامی است.",
    email: "یک ایمیل معتبر وارد کن.",
    phone: "شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.",
    min: "متن کوتاه است؛ حداقل {n} کاراکتر وارد کن.",
    select: "یک گزینه انتخاب کن."
  };

  function fieldError(field, key, n) {
    var msg = (MESSAGES[key] || "").replace("{n}", n);
    var wrap = field.closest("[data-field]") || field.parentElement;
    var err = wrap ? wrap.querySelector(".field-error") : null;
    field.setAttribute("aria-invalid", "true");
    if (err) { err.textContent = msg; err.hidden = false; }
  }
  function clearError(field) {
    var wrap = field.closest("[data-field]") || field.parentElement;
    var err = wrap ? wrap.querySelector(".field-error") : null;
    field.removeAttribute("aria-invalid");
    if (err) { err.hidden = true; }
  }
  function validateField(field) {
    var rules = (field.getAttribute("data-rules") || "").split(" ").filter(Boolean);
    var v = (field.value || "").trim();
    for (var i = 0; i < rules.length; i++) {
      var r = rules[i];
      if (r === "required" && !v) { fieldError(field, "required"); return false; }
      if (r === "email" && v && !isEmail(v)) { fieldError(field, "email"); return false; }
      if (r === "phone" && v && !isPhone(v)) { fieldError(field, "phone"); return false; }
      if (r === "phone-strict" && !isPhone(v)) { fieldError(field, "phone"); return false; }
      if (r.indexOf("min:") === 0 && v && v.length < parseInt(r.slice(4), 10)) {
        fieldError(field, "min", parseInt(r.slice(4), 10)); return false;
      }
      if (r === "select" && (!v || v === "")) { fieldError(field, "select"); return false; }
      if (r === "email-or-phone" && v && !isEmail(v) && !isPhone(v)) {
        fieldError(field, "email"); return false;
      }
    }
    clearError(field);
    return true;
  }

  d.querySelectorAll("form[data-validate]").forEach(function (form) {
    var fields = Array.prototype.slice.call(form.querySelectorAll("[data-rules]"));
    fields.forEach(function (f) {
      f.addEventListener("input", function () { if (f.getAttribute("aria-invalid")) validateField(f); });
      f.addEventListener("change", function () { if (f.getAttribute("aria-invalid")) validateField(f); });
      f.addEventListener("blur", function () { validateField(f); });
    });
    form.addEventListener("submit", function (e) {
      var ok = true;
      fields.forEach(function (f) { if (!validateField(f)) ok = false; });
      if (!ok) {
        e.preventDefault();
        var firstBad = form.querySelector('[aria-invalid="true"]');
        if (firstBad) firstBad.focus();
      }
    });
  });

  /* ---------- Copy SpotPlayer / Product License Key ---------- */
  d.querySelectorAll("[data-copy-license]").forEach(function (button) {
    button.addEventListener("click", function () {
      var row = button.closest("[data-license-row]") || button.closest(".license-key-row") || button.parentElement;
      var code = row ? row.querySelector("[data-license-key]") : null;
      var text = code ? code.textContent.trim() : (button.getAttribute("data-copy-license") || "");
      if (!text) return;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
          var original = button.textContent;
          button.textContent = "کپی شد ✓";
          window.toast("کلید لایسنس کپی شد.", "ok");
          setTimeout(function () { button.textContent = original; }, 1800);
        });
      }
    });
  });

  /* ---------- Ticket File Picker & Submit Guard ---------- */
  d.querySelectorAll("[data-ticket-file]").forEach(function (picker) {
    var input = picker.querySelector('input[type="file"]');
    var label = picker.querySelector(".ticket-file-text");
    var max = parseInt(picker.dataset.max || "0", 10);
    if (!input) return;
    input.addEventListener("change", function () {
      var file = input.files && input.files[0];
      if (file && max && file.size > max) {
        window.toast("حجم فایل بیشتر از حد مجاز است.", "error");
        input.value = "";
      }
      var current = input.files && input.files[0];
      picker.classList.toggle("has-file", !!current);
      if (label) label.textContent = current ? current.name : (label.dataset.empty || "انتخاب فایل");
    });
  });

  d.querySelectorAll("[data-ticket-form]").forEach(function (form) {
    form.addEventListener("submit", function () {
      var button = form.querySelector('button[type="submit"]');
      if (!button) return;
      setTimeout(function () { button.disabled = true; button.textContent = "در حال ارسال…"; }, 0);
    });
  });

  /* ---------- Article Reading Progress & TOC ---------- */
  var progressBar = d.querySelector("#readingProgress > span");
  var articleBody = d.querySelector(".article-body");
  if (progressBar && articleBody) {
    var updateProgress = function () {
      var rect = articleBody.getBoundingClientRect();
      var total = Math.max(1, articleBody.offsetHeight - window.innerHeight * 0.6);
      var pct = Math.min(100, Math.max(0, (-rect.top / total) * 100));
      progressBar.style.width = pct.toFixed(1) + "%";
    };
    updateProgress();
    window.addEventListener("scroll", updateProgress, { passive: true });
  }

  /* ---------- Expandable Long Course Prose ---------- */
  d.querySelectorAll("[data-prose-toggle]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var box = btn.previousElementSibling;
      if (!box || !box.hasAttribute("data-prose-clamp")) return;
      var expanded = box.classList.toggle("is-expanded");
      btn.setAttribute("aria-expanded", String(expanded));
      btn.textContent = expanded ? "بستن توضیحات اضافه" : "مشاهده توضیحات کامل دوره";
    });
  });

  /* ---------- Interactive Learning Path Stepper (#learning-path) ---------- */
  d.querySelectorAll("[data-learning-path]").forEach(function (section) {
    var tabs = Array.prototype.slice.call(section.querySelectorAll("[data-path-tab]"));
    var panels = Array.prototype.slice.call(section.querySelectorAll("[data-path-panel]"));
    var stage = section.querySelector("[data-path-stage]");
    if (!tabs.length || !panels.length) return;

    var activeBadgeClasses = ["bg-ink-900", "text-violet-300", "border-ink-900", "shadow-lift", "scale-105"];
    var idleBadgeClasses = ["bg-card", "text-ink-500", "border-border", "group-hover:border-violet-400"];
    var activeId = null;
    var switchToken = 0;
    var layered = false;

    panels.forEach(function (panel) {
      if (!panel.hidden) activeId = panel.getAttribute("data-path-panel");
    });

    function panelById(id) {
      for (var i = 0; i < panels.length; i++) {
        if (panels[i].getAttribute("data-path-panel") === id) return panels[i];
      }
      return null;
    }

    function heightFor(panel) {
      if (!stage || !panel) return 0;
      var cs = window.getComputedStyle(stage);
      var borderY = (parseFloat(cs.borderTopWidth) || 0) + (parseFloat(cs.borderBottomWidth) || 0);
      return Math.ceil(panel.offsetHeight + borderY);
    }

    function lockStage(panel, animate) {
      if (!stage || !panel || !layered) return;
      if (!animate) stage.style.transition = "none";
      stage.style.height = heightFor(panel) + "px";
      if (!animate) {
        void stage.offsetHeight;
        stage.style.transition = "";
      }
    }

    var sheenToken = 0;
    function playSheen() {
      if (!stage || reduceMotion) return;
      var token = ++sheenToken;
      stage.classList.remove("is-switching");
      void stage.offsetWidth;
      stage.classList.add("is-switching");
      window.setTimeout(function () {
        if (token !== sheenToken) return;
        stage.classList.remove("is-switching");
      }, 700);
    }

    function layerStage() {
      if (reduceMotion || !stage || layered || !activeId) return;
      var active = panelById(activeId);
      if (!active) return;
      active.classList.add("is-path-in", "is-path-settled");
      stage.classList.add("is-layered");
      layered = true;
      lockStage(active, false);
      if ("ResizeObserver" in window) {
        var ro = new ResizeObserver(function () {
          var current = panelById(activeId);
          if (!current || current.hidden) return;
          lockStage(current, true);
        });
        panels.forEach(function (panel) { ro.observe(panel); });
      }
    }

    function revealPanel(stepId) {
      var next = panelById(stepId);
      if (!next) return;
      panels.forEach(function (panel) {
        var on = panel === next;
        panel.hidden = !on;
        panel.classList.remove("is-path-in", "is-path-out", "is-path-settled");
        if (on) panel.removeAttribute("aria-hidden");
        else panel.setAttribute("aria-hidden", "true");
      });
      if (!reduceMotion && layered) {
        lockStage(next, true);
        void next.offsetWidth;
        next.classList.add("is-path-in");
      }
    }

    function activateStep(stepId, focusTab) {
      tabs.forEach(function (tab) {
        var isActive = tab.getAttribute("data-path-tab") === stepId;
        tab.setAttribute("aria-selected", String(isActive));
        tab.setAttribute("tabindex", isActive ? "0" : "-1");
        tab.classList.toggle("bg-accent/50", isActive);

        var badge = tab.querySelector("[data-path-badge]");
        if (badge) {
          activeBadgeClasses.forEach(function (c) { badge.classList.toggle(c, isActive); });
          idleBadgeClasses.forEach(function (c) { badge.classList.toggle(c, !isActive); });
        }

        var label = tab.querySelector("[data-path-label]");
        if (label) {
          label.classList.toggle("text-ink-900", isActive);
          label.classList.toggle("text-muted-foreground", !isActive);
          label.classList.toggle("group-hover:text-foreground", !isActive);
        }

        if (isActive && focusTab) {
          tab.focus();
          tab.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "nearest", inline: "center" });
        }
      });

      if (stepId === activeId) return;
      var prev = panelById(activeId);
      activeId = stepId;
      var token = ++switchToken;

      if (reduceMotion || !layered) {
        revealPanel(stepId);
        return;
      }

      if (prev) {
        prev.classList.remove("is-path-in", "is-path-settled");
        prev.classList.add("is-path-out");
      }
      playSheen();

      window.setTimeout(function () {
        if (token !== switchToken) return;
        revealPanel(stepId);
      }, prev ? 150 : 0);
    }

    layerStage();

    tabs.forEach(function (tab, idx) {
      tab.addEventListener("click", function () {
        activateStep(tab.getAttribute("data-path-tab"), false);
      });
      tab.addEventListener("keydown", function (e) {
        var nextIdx = null;
        if (e.key === "ArrowLeft") nextIdx = (idx + 1) % tabs.length;
        else if (e.key === "ArrowRight") nextIdx = (idx - 1 + tabs.length) % tabs.length;
        else if (e.key === "Home") nextIdx = 0;
        else if (e.key === "End") nextIdx = tabs.length - 1;
        if (nextIdx !== null) {
          e.preventDefault();
          activateStep(tabs[nextIdx].getAttribute("data-path-tab"), true);
        }
      });
    });
  });

  /* ---------- Radio Nil Audio Players (one at a time) ---------- */
  var radioPlayers = d.querySelectorAll("[data-radio-player]");
  if (radioPlayers.length) {
    var fmtTime = function (s) {
      if (!isFinite(s) || s < 0) return "MP3";
      var m = Math.floor(s / 60), sec = Math.floor(s % 60);
      return toFaDigits(m + ":" + (sec < 10 ? "0" : "") + sec);
    };
    var toFaDigits = function (s) {
      return String(s).replace(/\d/g, function (c) { return "۰۱۲۳۴۵۶۷۸۹"[c]; });
    };

    radioPlayers.forEach(function (card) {
      var audio = card.querySelector("[data-radio-audio]");
      var btn = card.querySelector("[data-radio-toggle]");
      if (!audio || !btn) return;
      var bar = card.querySelector("[data-radio-bar]");
      var track = card.querySelector("[data-radio-track]");
      var time = card.querySelector("[data-radio-time]");
      var icPlay = btn.querySelector("[data-icon-play]");
      var icPause = btn.querySelector("[data-icon-pause]");

      function setState(playing) {
        btn.setAttribute("aria-pressed", String(playing));
        btn.setAttribute("aria-label", playing ? "توقف پخش" : "پخش قسمت");
        if (icPlay) icPlay.hidden = playing;
        if (icPause) icPause.hidden = !playing;
      }

      btn.addEventListener("click", function () {
        if (audio.paused) {
          d.querySelectorAll("[data-radio-audio]").forEach(function (other) {
            if (other !== audio && !other.paused) other.pause();
          });
          audio.play().catch(function () {
            if (window.toast) window.toast("پخش فایل صوتی ممکن نشد.", "error");
          });
        } else {
          audio.pause();
        }
      });

      audio.addEventListener("play", function () { setState(true); });
      audio.addEventListener("pause", function () { setState(false); });
      audio.addEventListener("ended", function () {
        setState(false);
        if (bar) bar.style.width = "0%";
        if (track) track.setAttribute("aria-valuenow", "0");
        if (time) time.textContent = "MP3";
      });
      audio.addEventListener("timeupdate", function () {
        var pct = audio.duration ? (audio.currentTime / audio.duration) * 100 : 0;
        if (bar) bar.style.width = pct.toFixed(1) + "%";
        if (track) track.setAttribute("aria-valuenow", String(Math.round(pct)));
        if (time) time.textContent = fmtTime(audio.currentTime) + (audio.duration ? " / " + fmtTime(audio.duration) : "");
      });

      if (track) {
        track.addEventListener("click", function (e) {
          if (!audio.duration) return;
          var rect = track.getBoundingClientRect();
          // RTL: progress grows from the right edge
          var ratio = (rect.right - e.clientX) / rect.width;
          audio.currentTime = Math.min(1, Math.max(0, ratio)) * audio.duration;
        });
      }
    });
  }

  /* ---------- Card sliders (courses and reviews) ---------- */
  function sliderCards(track) {
    return Array.prototype.filter.call(track.children, function (node) {
      return node.nodeType === 1;
    });
  }

  function sliderGap(track) {
    var style = window.getComputedStyle(track);
    var gap = parseFloat(style.columnGap || style.gap);
    return isNaN(gap) ? 16 : gap;
  }

  function sliderVisible(track, list) {
    if (!list.length) return 1;
    var width = list[0].getBoundingClientRect().width + sliderGap(track);
    if (width < 2) return 1;
    return Math.max(1, Math.round(track.clientWidth / width));
  }

  function sliderIndex(track, list) {
    var rtl = window.getComputedStyle(track).direction === "rtl";
    var edge = rtl ? track.getBoundingClientRect().right : track.getBoundingClientRect().left;
    var best = 0;
    var bestDist = Infinity;
    list.forEach(function (card, index) {
      var rect = card.getBoundingClientRect();
      var pos = rtl ? rect.right : rect.left;
      var dist = Math.abs(pos - edge);
      if (dist < bestDist) {
        bestDist = dist;
        best = index;
      }
    });
    return best;
  }

  function syncSliderState(slider) {
    var track = slider ? slider.querySelector("[data-course-track]") : null;
    if (!track) return false;
    var canScroll = track.scrollWidth > track.clientWidth + 4;
    slider.classList.toggle("is-static", !canScroll);
    track.classList.toggle("is-draggable", canScroll);
    return canScroll;
  }

  function scrollCardIntoTrack(track, card, targetIndex) {
    var rtl = window.getComputedStyle(track).direction === "rtl";
    var trackRect = track.getBoundingClientRect();
    var cardRect = card.getBoundingClientRect();
    var delta = rtl ? cardRect.right - trackRect.right : cardRect.left - trackRect.left;
    var maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
    var start = track.scrollLeft;
    var target = start + delta;

    if (rtl) {
      if (start <= 0 && target <= 0) {
        target = Math.max(-maxScroll, Math.min(0, target));
      } else if (start >= 0 && target >= 0) {
        target = Math.max(0, Math.min(maxScroll, target));
      }
    } else {
      target = Math.max(0, Math.min(maxScroll, target));
    }

    track._slideToken = (track._slideToken || 0) + 1;
    track._slideTargetIndex = typeof targetIndex === "number" ? targetIndex : null;
    track.classList.add("is-sliding");

    if (reduceMotion || Math.abs(target - start) < 2) {
      track.scrollLeft = target;
      track._slideTargetIndex = null;
      track.classList.remove("is-sliding");
      return;
    }

    var token = track._slideToken;
    var change = target - start;
    var started = performance.now();
    function frame(now) {
      if (track._slideToken !== token) return;
      var progress = Math.min(1, (now - started) / 340);
      var eased = 1 - Math.pow(1 - progress, 3);
      track.scrollLeft = start + change * eased;
      if (progress < 1) {
        window.requestAnimationFrame(frame);
      } else {
        track.scrollLeft = target;
        track._slideTargetIndex = null;
        track.classList.remove("is-sliding");
      }
    }
    window.requestAnimationFrame(frame);
  }

  function stepSlider(slider, direction) {
    var track = slider ? slider.querySelector("[data-course-track]") : null;
    if (!track) return;
    if (!syncSliderState(slider)) return;
    var list = sliderCards(track);
    if (!list.length) return;
    var max = Math.max(0, list.length - sliderVisible(track, list));
    if (max <= 0) return;
    var current = typeof track._slideTargetIndex === "number"
      ? track._slideTargetIndex
      : sliderIndex(track, list);
    var index = current + direction;
    if (index > max) index = 0;
    else if (index < 0) index = max;
    scrollCardIntoTrack(track, list[index], index);
  }

  function bindSliders(root) {
    if (!root || !root.querySelectorAll) return;
    root.querySelectorAll("[data-course-slider]").forEach(function (slider) {
      var track = slider.querySelector("[data-course-track]");
      if (!track) return;
      syncSliderState(slider);
      if (slider.getAttribute("data-slider-ready") === "1") return;
      slider.setAttribute("data-slider-ready", "1");

      if ("ResizeObserver" in window) {
        var ro = new ResizeObserver(function () { syncSliderState(slider); });
        ro.observe(track);
      }

      track.addEventListener("dragstart", function (e) {
        if (track.scrollWidth > track.clientWidth + 4) e.preventDefault();
      });

      track.addEventListener("click", function (e) {
        if (track._suppressClickUntil && performance.now() < track._suppressClickUntil) {
          e.preventDefault();
          e.stopPropagation();
          track._suppressClickUntil = 0;
        }
      }, true);

      track.addEventListener("mousedown", function (e) {
        if (e.button !== 0) return;
        if (e.target && e.target.closest && e.target.closest("button, input, textarea, select, video, iframe")) return;
        if (track.scrollWidth <= track.clientWidth + 4) return;

        var startX = e.clientX;
        var startScroll = track.scrollLeft;
        var dragged = false;

        function onMove(ev) {
          var dx = ev.clientX - startX;
          if (!dragged && Math.abs(dx) > 6) {
            dragged = true;
            track._slideToken = (track._slideToken || 0) + 1;
            track._slideTargetIndex = null;
            track.classList.remove("is-sliding");
            track.classList.add("is-dragging");
          }
          if (dragged) {
            track.scrollLeft = startScroll - dx;
          }
        }

        function onUp() {
          window.removeEventListener("mousemove", onMove);
          window.removeEventListener("mouseup", onUp);
          track.classList.remove("is-dragging");
          if (dragged) {
            track._suppressClickUntil = performance.now() + 250;
          }
        }

        window.addEventListener("mousemove", onMove);
        window.addEventListener("mouseup", onUp);
      });
    });
  }

  d.addEventListener("click", function (event) {
    var target = event.target;
    if (!target || !target.closest) return;
    var btn = target.closest("[data-course-prev], [data-course-next]");
    if (!btn) return;
    var slider = btn.closest("[data-course-slider]");
    if (!slider) return;
    event.preventDefault();
    stepSlider(slider, btn.hasAttribute("data-course-next") ? 1 : -1);
  });

  bindSliders(d);
  if (d.readyState === "loading") {
    d.addEventListener("DOMContentLoaded", function () { bindSliders(d); });
  }
  window.addEventListener("load", function () { bindSliders(d); });
  window.addEventListener("resize", function () {
    d.querySelectorAll("[data-course-slider]").forEach(syncSliderState);
  });

  function hookElementorSliders() {
    if (!window.elementorFrontend || !window.elementorFrontend.hooks) return;
    window.elementorFrontend.hooks.addAction("frontend/element_ready/global", function ($scope) {
      bindSliders(($scope && $scope[0]) || d);
    });
  }

  if (window.elementorFrontend && window.elementorFrontend.hooks) hookElementorSliders();
  else window.addEventListener("elementor/frontend/init", hookElementorSliders);

  /* ---------- Review video lightbox ---------- */
  function reviewBoxFrom(node) {
    var root = node && node.closest ? node.closest("[data-reviews]") : null;
    return root ? root.querySelector("[data-review-lightbox]") : null;
  }

  function closeReview(box) {
    if (!box) return;
    var stage = box.querySelector("[data-review-stage]");
    if (stage) stage.replaceChildren();
    if (typeof box.close === "function" && box.open) box.close();
    else box.removeAttribute("open");
    if (box._trigger && typeof box._trigger.focus === "function") {
      try { box._trigger.focus({ preventScroll: true }); } catch (e) {}
    }
  }

  d.addEventListener("click", function (event) {
    var target = event.target;
    if (!target || !target.closest) return;
    var open = target.closest("[data-review-open]");
    if (open) {
      event.preventDefault();
      var box = reviewBoxFrom(open);
      var stage = box ? box.querySelector("[data-review-stage]") : null;
      var src = open.getAttribute("data-video-src") || "";
      var kind = open.getAttribute("data-video-kind") || "file";
      if (!box || !stage || !/^https?:\/\//i.test(src)) return;
      box._trigger = open;
      stage.replaceChildren();
      if (kind === "file") {
        var video = d.createElement("video");
        video.controls = true;
        video.autoplay = true;
        video.playsInline = true;
        video.src = src;
        stage.appendChild(video);
      } else {
        var frame = d.createElement("iframe");
        frame.src = src;
        frame.title = "ویدیو رضایت دانشجو";
        frame.allow = "autoplay; fullscreen; picture-in-picture";
        frame.allowFullscreen = true;
        stage.appendChild(frame);
      }
      var scrollX = window.scrollX;
      var scrollY = window.scrollY;
      if (typeof box.showModal === "function") {
        if (!box.open) box.showModal();
      } else {
        box.setAttribute("open", "open");
      }
      var closeBtn = box.querySelector("[data-review-close]");
      if (closeBtn && typeof closeBtn.focus === "function") {
        try { closeBtn.focus({ preventScroll: true }); } catch (e) {}
      }
      if (window.scrollY !== scrollY || window.scrollX !== scrollX) {
        window.scrollTo({ left: scrollX, top: scrollY, behavior: "instant" });
      }
      return;
    }

    if (target.closest("[data-review-close]") || (target.matches && target.matches("[data-review-lightbox]"))) {
      closeReview(target.closest("[data-review-lightbox]"));
    }
  });

  d.addEventListener("close", function (event) {
    if (event.target && event.target.matches && event.target.matches("[data-review-lightbox]")) {
      var stage = event.target.querySelector("[data-review-stage]");
      if (stage) stage.replaceChildren();
    }
  }, true);

  /* ---------- Flash URL Toast (newsletter / contact) ---------- */
  var params = new URLSearchParams(window.location.search);
  var nl = params.get("newsletter");
  if (nl === "ok") window.toast("عضویتت در خبرنامه با موفقیت ثبت شد!", "ok");
  else if (nl === "invalid") window.toast("ایمیل واردشده معتبر نیست.", "error");
  else if (nl === "limit") window.toast("تعداد تلاش‌ها زیاد است؛ کمی بعد دوباره امتحان کن.", "error");
  var ct = params.get("contact");
  if (ct === "ok") window.toast("پیامت با موفقیت ثبت شد؛ خیلی زود پاسخ می‌دم.", "ok");
  else if (ct === "invalid") window.toast("لطفاً نام، ایمیل یا موبایل معتبر و متن پیام را کامل وارد کن.", "error");
  else if (ct === "limit") window.toast("تعداد پیام‌ها زیاد است؛ کمی بعد دوباره امتحان کن.", "error");
  else if (ct === "expired") window.toast("نشست فرم منقضی شد؛ لطفاً صفحه را تازه کن و دوباره بفرست.", "error");

  /* ---------- Code block copy ---------- */
  d.querySelectorAll("[data-code-block]").forEach(function (block) {
    var btn = block.querySelector("[data-copy-code]");
    var code = block.querySelector("code") || block.querySelector("pre");
    if (!btn || !code) return;
    btn.addEventListener("click", function () {
      var text = code.textContent || "";
      var done = function () {
        var prev = btn.textContent;
        btn.textContent = "کپی شد";
        setTimeout(function () { btn.textContent = prev; }, 1600);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () {
          window.toast("کپی نشد؛ دستی انتخاب کن.", "error");
        });
      } else {
        var ta = d.createElement("textarea");
        ta.value = text;
        d.body.appendChild(ta);
        ta.select();
        try { d.execCommand("copy"); done(); } catch (e) {}
        ta.remove();
      }
    });
  });

  /* ---------- Dismissible announcement bar ---------- */
  var ann = d.querySelector("[data-announcement-bar]");
  if (ann) {
    var annKey = "nasim_ann_dismiss_" + (ann.getAttribute("data-announcement-key") || "default");
    try {
      if (window.localStorage.getItem(annKey) === "1") {
        ann.hidden = true;
        d.body.classList.remove("has-announcement");
        syncChromeSpacer();
      }
    } catch (e) {}
    var annBtn = ann.querySelector("[data-announcement-dismiss]");
    if (annBtn) {
      annBtn.addEventListener("click", function () {
        ann.hidden = true;
        d.body.classList.remove("has-announcement");
        syncChromeSpacer();
        try { window.localStorage.setItem(annKey, "1"); } catch (e) {}
      });
    }
  }

  /* ---------- Campaign popup ---------- */
  var popup = d.querySelector("[data-campaign-popup]");
  if (popup) {
    var popupKey = "nasim_popup_" + (popup.getAttribute("data-popup-key") || "default");
    var already = false;
    try { already = window.localStorage.getItem(popupKey) === "1"; } catch (e) {}
    if (!already) {
      setTimeout(function () {
        popup.hidden = false;
      }, reduceMotion ? 200 : 900);
    }
    popup.querySelectorAll("[data-popup-close]").forEach(function (el) {
      el.addEventListener("click", function () {
        popup.hidden = true;
        try { window.localStorage.setItem(popupKey, "1"); } catch (e) {}
      });
    });
    d.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && !popup.hidden) {
        popup.hidden = true;
        try { window.localStorage.setItem(popupKey, "1"); } catch (e2) {}
      }
    });
  }
})();
