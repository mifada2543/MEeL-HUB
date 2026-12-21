(function () {
  "use strict";
  var I18N = window.MEEL_I18N || { js: function (key, fallback, params) {
    if (!params) return fallback;
    return String(fallback).replace(/\{(\w+)\}/g, function (m, n) {
      return Object.prototype.hasOwnProperty.call(params, n) ? params[n] : m;
    });
  } };
  document.addEventListener("DOMContentLoaded", function () {
    if (typeof lucide !== "undefined") lucide.createIcons();

    var trigger = document.getElementById("action-dropdown-trigger");
    var panel = document.getElementById("action-dropdown-panel");
    var actionInput = document.getElementById("action-input");
    var actionLabel = document.getElementById("action-dropdown-label");
    if (trigger && panel) {
      trigger.addEventListener("click", function (e) {
        e.stopPropagation();
        panel.classList.toggle("hidden");
      });
      panel.querySelectorAll(".action-dropdown-option").forEach(function (opt) {
        opt.addEventListener("click", function () {
          var val = this.dataset.value || "";
          if (actionInput) actionInput.value = val;
          if (actionLabel) actionLabel.textContent = val || I18N.js('js.activity_log.all_actions', 'Semua Aksi');
          panel
            .querySelectorAll(".action-dropdown-option")
            .forEach(function (o) {
              o.classList.toggle("active", o.dataset.value === val);
            });
          panel.classList.add("hidden");
        });
      });
      document.addEventListener("click", function () {
        if (!panel.classList.contains("hidden")) {
          panel.classList.add("hidden");
        }
      });
    }

    var searchInput = document.getElementById("search-input");
    if (searchInput) {
      searchInput.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
          e.preventDefault();
          submitFilters();
        }
      });
    }

    var uqSearch = document.getElementById("uq-search-input");
    if (uqSearch) {
      uqSearch.addEventListener("keydown", function (e) {
        if (e.key === "Enter") { e.preventDefault(); submitUqFilters(); }
      });
    }
    document.addEventListener("click", function (e) {
      var uqPanel = document.getElementById("uq-status-dropdown-panel");
      var uqTrigger = document.getElementById("uq-status-dropdown-trigger");
      if (uqPanel && uqTrigger && !uqPanel.contains(e.target) && !uqTrigger.contains(e.target)) {
        uqPanel.classList.add("hidden");
      }
    });
  });

  window.selectDays = function (val) {
    var input = document.getElementById("days-input");
    if (input) input.value = val;
    document.querySelectorAll(".pill-btn[data-days]").forEach(function (btn) {
      btn.classList.toggle("active-blue", parseInt(btn.dataset.days) === val);
    });
  }

  window.selectClearDays = function (val) {
    var input = document.getElementById("clear-days-input");
    if (input) input.value = val;
    document.querySelectorAll("[data-clear-days]").forEach(function (btn) {
      btn.classList.toggle(
        "active-red",
        parseInt(btn.dataset.clearDays) === val,
      );
    });
  };

  window.submitFilters = function () {
    var action = document.getElementById("action-input");
    var q = document.getElementById("search-input");
    var days = document.getElementById("days-input");
    var params = new URLSearchParams();
    if (action && action.value) params.set("action", action.value);
    if (q && q.value.trim()) params.set("q", q.value.trim());
    if (days && days.value) params.set("days", days.value);

    window.location.href = "activity-log?" + params.toString();
  };

  window.toggleActionDropdown = function () {
    var panel = document.getElementById("action-dropdown-panel");
    if (panel) panel.classList.toggle("hidden");
  };

  window.selectAction = function (val) {
    var input = document.getElementById("action-input");
    var label = document.getElementById("action-dropdown-label");
    if (input) input.value = val;
    if (label) label.textContent = val || I18N.js('js.activity_log.all_actions', 'Semua Aksi');
    var panel = document.getElementById("action-dropdown-panel");
    if (panel) {
      panel.querySelectorAll(".action-dropdown-option").forEach(function (o) {
        o.classList.toggle("active", o.dataset.value === val);
      });
      panel.classList.add("hidden");
    }
  };

  window.toggleUqStatusDropdown = function () {
    var panel = document.getElementById("uq-status-dropdown-panel");
    if (panel) panel.classList.toggle("hidden");
  };

  window.selectUqStatus = function (val) {
    var input = document.getElementById("uq-status-input");
    var label = document.getElementById("uq-status-dropdown-label");
    var labels = {"": "Semua Status", processing: "Processing", completed: "Completed", failed: "Failed"};
    if (input) input.value = val;
    if (label) label.textContent = labels[val] || "Semua Status";
    var panel = document.getElementById("uq-status-dropdown-panel");
    if (panel) {
      panel.querySelectorAll(".action-dropdown-option").forEach(function (o) {
        o.classList.toggle("active", o.dataset.value === val);
      });
      panel.classList.add("hidden");
    }
  };
/* reference build: MEeL-C5H9NO2 [5f4bcd3940529c13] */

  window.selectUqDays = function (val) {
    var input = document.getElementById("uq-days-input");
    if (input) input.value = val;
    document.querySelectorAll("#uq-days-input ~ .flex .pill-btn[data-days]").forEach(function (btn) {
      btn.classList.toggle("active-green", parseInt(btn.dataset.days) === val);
    });
  };

  window.selectUqClearDays = function (val) {
    var input = document.getElementById("uq-clear-days-input");
    if (input) input.value = val;
  };

  window.submitUqFilters = function () {
    var status = document.getElementById("uq-status-input");
    var q = document.getElementById("uq-search-input");
    var days = document.getElementById("uq-days-input");
    var params = new URLSearchParams();
    params.set("tab", "uploads");
    if (status && status.value) params.set("status", status.value);
    if (q && q.value.trim()) params.set("q", q.value.trim());
    if (days && days.value) params.set("days", days.value);
    window.location.href = "activity-log?" + params.toString();
  };

  window.previewExport = function (format) {
    var params = new URLSearchParams(window.location.search);
    params.set("preview", "1");
    params.set("format", format);
    var previewUrl = "?" + params.toString();
    params.delete("preview");
    params.set("export", format);
    var downloadUrl = "?" + params.toString();
    var formatLabels = { csv: "CSV", json: "JSON", xls: "Excel (XLS)" };
    var formatIcons = {
      csv: "file-down",
      json: "file-code",
      xls: "file-spreadsheet",
    };
    var accentColors = { csv: "#10b981", json: "#0ea5e9", xls: "#8b5cf6" };
    fetch(previewUrl)
      .then(function (res) {
        if (!res.ok) throw new Error(I18N.js('js.activity_log.preview_failed', 'Gagal memuat preview'));
        return res.json();
      })
      .then(function (data) {
        var escaped = data.content
          .replace(/&/g, "&amp;")
          .replace(/</g, "&lt;")
          .replace(/>/g, "&gt;");

        Swal.fire({
          title: I18N.js('js.activity_log.preview_title', 'Pratinjau — {format}', { format: formatLabels[format] }),
          html:
            '<div style="text-align:left">' +
            '<div style="display:flex;align-items:center;justify-content:space-between;font-size:10px;color:#6b7280;text-transform:uppercase;letter-spacing:.1em;font-weight:800;margin-bottom:10px">' +
            '<span><svg style="width:12px;height:12px;display:inline;margin-right:4px;vertical-align:middle" data-lucide="list" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>' +
            I18N.js('js.activity_log.showing_rows', 'Menampilkan {shown} dari {total} baris', { shown: data.preview_count, total: data.total }) +
            '</span>' +
            '<span style="font-family:ui-monospace,monospace;color:' +
            accentColors[format] +
            '">.' +
            format +
            "</span>" +
            "</div>" +
            '<pre style="max-height:420px;overflow-y:auto;background:#090c12;border:1px solid rgba(255,255,255,.06);border-radius:10px;padding:14px;font-size:11px;line-height:1.7;font-family:ui-monospace,monospace;color:#d1d5db;white-space:pre-wrap;word-break:break-all;margin:0 0 12px 0">' +
            escaped +
            "</pre>" +
            '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
            '<span style="font-size:9px;color:#4b5563">' +
            I18N.js('js.activity_log.total_rows', 'Total {total} baris', { total: data.total }) +
            '</span>' +
            '<button id="swal-download-btn" style="background:#1e293b;border:1px solid rgba(255,255,255,.08);color:#fff;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.1em;padding:8px 18px;border-radius:10px;cursor:pointer;display:inline-flex;align-items:center;gap:6px;transition:all .15s" data-href="' +
            downloadUrl +
            '">' +
            '<svg style="width:14px;height:14px" data-lucide="' +
            formatIcons[format] +
            '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v14"/><path d="m19 9-7 7-7-7"/><path d="M5 21h14"/></svg> Download ' +
            formatLabels[format] +
            "</button>" +
            "</div>" +
            "</div>",
          background: "#0e1118",
          color: "#fff",
          width: "800px",
          showConfirmButton: false,
          showCloseButton: true,
          customClass: {
            closeButton: "text-gray-500 hover:text-white text-lg",
          },
          didOpen: function () {
            if (typeof lucide !== "undefined") lucide.createIcons();
            var btn = document.getElementById("swal-download-btn");
            if (btn) {
              btn.addEventListener("mouseenter", function () {
                this.style.background = "#334155";
              });
              btn.addEventListener("mouseleave", function () {
                this.style.background = "#1e293b";
              });
              btn.addEventListener("click", function () {
                window.location.href = this.dataset.href;
              });
            }
          },
        });
      })
      .catch(function (err) {
        Swal.fire({
          title: I18N.js('js.activity_log.failed_title', 'Gagal!'),
          text: I18N.js('js.activity_log.preview_load_error', 'Tidak dapat memuat preview: {message}', { message: err.message }),
          icon: "error",
          confirmButtonText: I18N.js('js.upload.got_it', 'Mengerti'),
          background: "#0e1118",
          color: "#fff",
          confirmButtonColor: "#2563eb",
        });
      });
  };
})();
