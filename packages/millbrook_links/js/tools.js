(function () {
  function qs(sel, root) {
    return (root || document).querySelector(sel);
  }

  function qsa(sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
  }

  function appUrlBase() {
    var preview = qs("[data-ml-slug-preview]");
    if (!preview) return "";
    var text = preview.textContent || "";
    var idx = text.indexOf("/go/");
    return idx >= 0 ? text.slice(0, idx) : "";
  }

  qsa("[data-ml-copy]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var value = btn.getAttribute("data-ml-copy") || "";
      if (!value) return;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(value);
      } else {
        window.prompt("Copy this URL", value);
      }
    });
  });

  var form = qs("[data-ml-link-form]");
  if (!form) return;

  var slug = qs("[data-ml-slug]", form);
  var preview = qs("[data-ml-slug-preview]");
  var fg = qs("[data-ml-fg]", form);
  var bg = qs("[data-ml-bg]", form);
  var logo = qs("[data-ml-logo]", form);
  var contrastEl = qs("[data-ml-contrast]");
  var qrImage = qs("[data-ml-qr-image]");
  var qrDownloadPng = qs("[data-ml-qr-download-png]");
  var qrDownloadSvg = qs("[data-ml-qr-download-svg]");
  var base = appUrlBase();

  function refreshSlugPreview() {
    if (!slug || !preview) return;
    var value = (slug.value || "your-slug")
      .toLowerCase()
      .replace(/[^a-z0-9-]+/g, "-")
      .replace(/^-+|-+$/g, "");
    preview.textContent = (base || "") + "/go/" + (value || "your-slug");
  }

  function buildQrUrl(format, download) {
    if (!qrImage) return "";
    var url = new URL(qrImage.getAttribute("data-base"), window.location.origin);
    if (fg) url.searchParams.set("fg", fg.value);
    if (bg) url.searchParams.set("bg", bg.value);
    if (logo) url.searchParams.set("logo", logo.checked ? "1" : "0");
    url.searchParams.set("format", format || "png");
    if (download) url.searchParams.set("download", "1");
    return url;
  }

  function refreshQr() {
    if (!qrImage) return;
    var previewUrl = buildQrUrl("png", false);
    previewUrl.searchParams.set("t", String(Date.now()));
    qrImage.src = previewUrl.toString();

    if (qrDownloadPng) {
      qrDownloadPng.href = buildQrUrl("png", true).toString();
    }
    if (qrDownloadSvg) {
      qrDownloadSvg.href = buildQrUrl("svg", true).toString();
    }
  }

  function refreshContrast() {
    if (!fg || !bg || !contrastEl) return;
    var body = new FormData();
    body.append("fg", fg.value);
    body.append("bg", bg.value);
    fetch("/tools/links/contrast_check", {
      method: "POST",
      body: body,
      credentials: "same-origin",
    })
      .then(function (r) {
        return r.json();
      })
      .then(function (data) {
        contrastEl.textContent = data.message || "";
        if (data.ok) contrastEl.removeAttribute("data-bad");
        else contrastEl.setAttribute("data-bad", "1");
        if (data.warn) contrastEl.setAttribute("data-warn", "1");
        else contrastEl.removeAttribute("data-warn");
      })
      .catch(function () {});
  }

  if (slug) slug.addEventListener("input", refreshSlugPreview);
  [fg, bg, logo].forEach(function (el) {
    if (!el) return;
    el.addEventListener("input", function () {
      refreshContrast();
      refreshQr();
    });
    el.addEventListener("change", function () {
      refreshContrast();
      refreshQr();
    });
  });

  refreshSlugPreview();
  refreshQr();
})();
