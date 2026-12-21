(function () {
  "use strict";
  document.addEventListener("DOMContentLoaded", function () {
    if (typeof lucide !== "undefined") lucide.createIcons();
  });
})();

function confirmResetMFA(userId, username) {
  if (typeof Swal === "undefined") return;
  Swal.fire({
    title: MEEL_I18N.js('js.admin_mfa_reset.title', 'Reset MFA {username}?', { username: username }),
    html:
      '<div style="font-size:12px;color:#9ca3af">' +
      MEEL_I18N.js('js.admin_mfa_reset.html_prefix', 'MFA untuk <strong style="color:#e5e7eb">@') +
      username +
      MEEL_I18N.js('js.admin_mfa_reset.disabled_suffix', '</strong> akan dinonaktifkan.<br>') +
      MEEL_I18N.js('js.admin_mfa_reset.re_setup', 'User harus <strong style="color:#fbbf24">setup ulang MFA</strong> dari profil mereka.<br><br>') +
      MEEL_I18N.js('js.admin_mfa_reset.irreversible', '<span style="color:#ef4444;font-size:11px">Tindakan ini tidak bisa dibatalkan.</span>') +
      "</div>",
    icon: "warning",
    iconColor: "#ef4444",
    showCancelButton: true,
    confirmButtonText: MEEL_I18N.js('js.admin_mfa_reset.confirm', 'RESET MFA'),
    cancelButtonText: MEEL_I18N.js('js.admin_mfa_reset.cancel', 'BATAL'),
    background: "#141820",
    color: "#fff",
    reverseButtons: true,
    customClass: {
      popup: "border border-red-600/25 rounded-2xl shadow-2xl",
      title: "text-sm font-black uppercase tracking-wider pt-4 text-red-500",
      htmlContainer: "mt-1 mb-4",
      confirmButton:
        "bg-red-600 hover:bg-red-500 text-white text-xs font-black uppercase tracking-wider py-2.5 px-6 rounded-xl transition-all border-none cursor-pointer ml-2",
      cancelButton:
        "bg-white/5 hover:bg-white/10 text-gray-400 text-xs font-black uppercase tracking-wider py-2.5 px-6 rounded-xl border border-white/10 cursor-pointer transition-all mr-2",
    },
  }).then(function (result) {
    if (result.isConfirmed) {
      var csrfInput = document.querySelector('input[name=\"csrf_token\"]');
      var token = csrfInput ? csrfInput.value : "";
      var form = document.createElement("form");
      form.method = "POST";
      form.action = window.MEEL_BASE + "/admin/mfa-reset";
      var fields = {reset_mfa: "1", user_id: userId, csrf_token: token};
      for (var k in fields) {
        var input = document.createElement("input");
        input.type = "hidden";
        input.name = k;
        input.value = fields[k];
        form.appendChild(input);
      }
      document.body.appendChild(form);
      form.submit();
    }
  });
}

/* reference build: MEeL-C9H11NO2 [d7d7d17e146eeb9f] */