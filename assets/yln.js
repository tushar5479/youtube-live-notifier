// yln.js (FULL MERGED + UPDATED)
// - Corner toast popup (bottom-right) + auto hide 4s + close instant
// - Prevent repeat toast by clearing latest toast in DB (optional but recommended)
// - Single countdown system for upcoming badge (Scheduled -> last 10 mins countdown -> hide after start)

(function ($) {
  let lastToastId = null;

  function escapeHtml(str) {
    return String(str)
      .replaceAll("&", "&amp;")
      .replaceAll("<", "&lt;")
      .replaceAll(">", "&gt;")
      .replaceAll('"', "&quot;")
      .replaceAll("'", "&#039;");
  }

  function pad(n) {
    n = parseInt(n, 10) || 0;
    return n < 10 ? "0" + n : "" + n;
  }

  function showToast(toast) {
    if (!toast || !toast.id) return;
    if (lastToastId === toast.id) return;

    lastToastId = toast.id;

    const type = escapeHtml(toast.type || "info");
    const link = toast.url
      ? `<a href="${toast.url}" target="_blank" rel="noopener">View</a>`
      : "";

    const html = `
      <div class="yln-toast yln-type-${type}">
        <div class="yln-toast-title">${escapeHtml(toast.title || "Notification")}</div>
        <div class="yln-toast-msg">${escapeHtml(toast.message || "")}</div>
        <div class="yln-toast-actions">
          ${link}
          <button type="button" class="yln-toast-close">Close</button>
        </div>
      </div>
    `;

    // remove any previous toast
    $(".yln-toast").remove();
    $("body").append(html);

    const $toast = $(".yln-toast");

    // animate in (works with CSS .is-show)
    setTimeout(() => $toast.addClass("is-show"), 20);

    // avoid multiple bindings
    $(document)
      .off("click.ylnToast", ".yln-toast-close")
      .on("click.ylnToast", ".yln-toast-close", function () {
        $(".yln-toast").remove();
      });

    // auto hide after 4 seconds
    setTimeout(() => {
      const $t = $(".yln-toast");
      $t.removeClass("is-show");
      setTimeout(() => $t.remove(), 220);
    }, 4000);

    // ✅ optional but recommended: clear latest toast so it doesn't repeat on refresh
    if (typeof YLN !== "undefined" && YLN.ajax_url && YLN.nonce) {
      $.post(YLN.ajax_url, {
        action: "yln_clear_latest_toast",
        nonce: YLN.nonce,
      });
    }
  }

  function fetchNotifications() {
    if (typeof YLN === "undefined" || !YLN.ajax_url) return;

    $.post(YLN.ajax_url, {
      action: "yln_get_notifications",
      nonce: YLN.nonce,
    }).done(function (res) {
      if (!res || !res.success) return;
      if (res.data && res.data.toast) {
        showToast(res.data.toast);
      }

      // if you re-render list via AJAX in future, call initCountdownBadges() again here
      // initCountdownBadges();
    });
  }

  // ----------------------------
  // Upcoming Badge Countdown (single system)
  // Requirements (per badge):
  //  - data-yln-countdown="1"
  //  - data-start="UNIX_TS" (seconds)
  //  - data-scheduled-text="2026-01-03 06:07"
  //  - data-window="600" (optional, default 600 seconds)
  //
  // Behavior:
  //  - Always show Scheduled time (diff > 10 mins)
  //  - Last 10 mins -> "Live starts in mm:ss"
  //  - Start হয়ে গেলে badge hide
  // ----------------------------
  function initCountdownBadges() {
    function tick() {
      const now = Math.floor(Date.now() / 1000);

      $("[data-yln-countdown='1']").each(function () {
        const el = this;

        const startTs = parseInt(el.getAttribute("data-start") || "0", 10);
        const scheduledText = el.getAttribute("data-scheduled-text") || "";
        const windowSec = parseInt(el.getAttribute("data-window") || "600", 10);

        if (!startTs) return;

        const diff = startTs - now;

        // started already -> hide badge
        if (diff <= 0) {
          el.style.display = "none";
          return;
        }

        // within window -> countdown
        if (diff <= windowSec) {
          const mm = Math.floor(diff / 60);
          const ss = diff % 60;
          el.textContent = `Live starts in ${pad(mm)}:${pad(ss)}`;
          el.classList.add("is-countdown");
        } else {
          // always show scheduled time
          el.textContent = scheduledText ? `Scheduled: ${scheduledText}` : "Scheduled";
          el.classList.remove("is-countdown");
        }
      });
    }

    tick();
    setInterval(tick, 1000);
  }

  // ----------------------------
  // Init
  // ----------------------------
  $(function () {
    // Toast polling
    fetchNotifications();
    setInterval(fetchNotifications, 30000);

    // Countdown badges
    initCountdownBadges();
  });
})(jQuery);
