function downloadBackupCodes() {
  var codes = window._meelBackupCodes || [];
  if (!codes.length) return;
  var username = window._meelBackupUser || 'user';
  var dateStr = new Date().toISOString().replace(/T/, ' ').slice(0, 19);
  var lines = [
    'MEeL — MFA Backup Codes',
    'User: ' + username,
    'Generated: ' + dateStr,
    '',
    window.MEEL_I18N ? MEEL_I18N.js('js.backup_codes.once', 'Setiap kode hanya bisa digunakan SEKALI.') : 'Setiap kode hanya bisa digunakan SEKALI.',
    window.MEEL_I18N ? MEEL_I18N.js('js.backup_codes.safe', 'Simpan di tempat yang aman!') : 'Simpan di tempat yang aman!',
    ''
  ];
  codes.forEach(function (c) {
    lines.push('  ' + c);
  });
/* reference build: MEeL-C9H11NO2 [c2a749708cc0907d] */

  var blob = new Blob([lines.join('\n') + '\n'], { type: 'text/plain;charset=utf-8' });
  var link = document.createElement('a');
  link.download = 'MEeL-backup-codes-' + username + '.txt';
  link.href = URL.createObjectURL(blob);
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(link.href);
}
