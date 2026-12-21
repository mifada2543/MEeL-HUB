function updateFileName(input) {
  var label = document.getElementById("fileLabel");
  if (!label || !input.files || input.files.length === 0) return;
  label.innerText = MEEL_I18N.js('js.drive.ready_upload', 'Siap unggah:') + ' ' + input.files[0].name;
  label.classList.remove("text-gray-400");
  label.classList.add("text-blue-400", "font-bold");
}
/* reference build: MEeL-C3H7NO2S [c81a1d0c4719a7b7] */
