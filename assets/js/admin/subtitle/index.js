/* reference build: MEeL-C₁₀H₁₅N [e6bec914688dd817] */
(function (global) {
  "use strict";
  function qs(root, value) { return typeof value === "string" ? root.querySelector(value) : value; }
  function init(options) {
    options = options || {};
    var root = qs(document, options.root || "[data-subtitle-editor]");
    if (!root || !global.MeelSubtitleEditor) return null;
    var video = qs(root, options.video || "video"), file = qs(root, options.file || "input[type=file]"), form = qs(root, options.form || "form"), field = qs(root, options.field || "textarea[name=subtitle_content]"), rows = qs(root, options.rows || "[data-subtitle-rows]"), preview = qs(root, options.preview || "[data-subtitle-preview]");
    var cues = [], track, url;
    var draftKey = form && form.dataset.subtitleDraftKey, draftStatus = qs(root, "[data-subtitle-draft-status]");
    function saveDraft() {
      if (!draftKey || !field) return;
      try { localStorage.setItem(draftKey, JSON.stringify({ content: global.MeelSubtitleEditor.serialize(cues), savedAt: Date.now() })); if (draftStatus) draftStatus.textContent = form.dataset.labelDraftSaved || "Draft saved in this browser"; } catch (e) {}
    }
    function sync() {
      if (field) field.value = global.MeelSubtitleEditor.serialize(cues);
      render();
      saveDraft();
      if (!rows) return;
      rows.replaceChildren();
      cues.forEach(function (cue, index) {
        var row = document.createElement("div"); row.className = "subtitle-row";
        ["start", "end", "text"].forEach(function (key) {
          var input = document.createElement(key === "text" ? "textarea" : "input"); input.value = key === "text" ? cue.text : global.MeelSubtitleEditor.timestamp(cue[key]); input.dataset.key = key; input.setAttribute("aria-label", key === "text" ? (form.dataset.labelCueText || "Cue text") : key === "start" ? (form.dataset.labelCueStart || "Cue start time") : (form.dataset.labelCueEnd || "Cue end time")); row.appendChild(input);
          input.addEventListener("change", function () { cue[key] = key === "text" ? input.value : global.MeelSubtitleEditor.parseTime(input.value); sync(); });
        });
        var remove = document.createElement("button"); remove.type = "button"; remove.textContent = (form && form.dataset.labelDelete) || "Delete row"; remove.setAttribute("aria-label", remove.textContent + " " + String(index + 1)); remove.addEventListener("click", function () { cues.splice(index, 1); sync(); }); row.appendChild(remove); rows.appendChild(row);
      });
    }
    function load(text, name) { cues = global.MeelSubtitleEditor.parse(text, /\.srt$/i.test(name) ? "srt" : "vtt"); sync(); }
    function restoreDraft() {
      if (!draftKey || !field) return false;
      try { var draft = JSON.parse(localStorage.getItem(draftKey) || "null"); if (draft && draft.content && draft.content !== field.value) { load(draft.content, "draft.vtt"); return true; } } catch (e) {}
      return false;
    }
    function render() {
      if (!video || !preview) return;
      if (url) URL.revokeObjectURL(url);
      url = URL.createObjectURL(new Blob([global.MeelSubtitleEditor.serialize(cues)], { type: "text/vtt" }));
      if (track) track.remove(); track = document.createElement("track"); track.kind = "subtitles"; track.default = true; track.src = url; video.appendChild(track); preview.hidden = false;
    }
    function setSource() {
      if (!video || !global.MEEL_SUBTITLE_CONFIG || !global.MEEL_SUBTITLE_CONFIG.hls) return;
      if (global.Hls && global.Hls.isSupported()) { var hls = new global.Hls(); hls.loadSource(global.MEEL_SUBTITLE_CONFIG.source); hls.attachMedia(video); return; }
      video.src = global.MEEL_SUBTITLE_CONFIG.source;
    }
    if (file) file.addEventListener("change", function () { var f = file.files && file.files[0]; if (!f) return; var reader = new FileReader(); reader.onload = function () { load(reader.result, f.name); }; reader.readAsText(f); });
    root.querySelectorAll("[data-subtitle-add]").forEach(function (button) { button.addEventListener("click", function () { cues.push({ id: String(cues.length + 1), start: video ? Math.floor(video.currentTime * 1000) : 0, end: video ? Math.floor(video.currentTime * 1000) + 2000 : 2000, text: "", settings: "" }); sync(); }); });
    root.querySelectorAll("[data-subtitle-play]").forEach(function (button) { button.addEventListener("click", function () { if (video) video.paused ? video.play() : video.pause(); }); });
    root.querySelectorAll("[data-subtitle-seek]").forEach(function (button) { button.addEventListener("click", function () { if (video) video.currentTime = Math.max(0, video.currentTime + Number(button.dataset.subtitleSeek || 0)); }); });
    root.querySelectorAll("[data-subtitle-toggle-preview]").forEach(function (button) { button.addEventListener("click", function () { if (!preview) return; var hidden = !preview.hidden; preview.hidden = hidden; button.textContent = hidden ? (button.dataset.labelShow || "Show preview") : (button.dataset.labelHide || "Hide preview"); button.setAttribute("aria-expanded", hidden ? "false" : "true"); }); });
    root.querySelectorAll("[data-subtitle-mark]").forEach(function (button) { button.addEventListener("click", function () { if (!cues.length || !video) return; var cue = cues[cues.length - 1]; cue[button.dataset.subtitleMark === "start" ? "start" : "end"] = Math.floor(video.currentTime * 1000); sync(); }); });
    setSource();
    if (!restoreDraft() && field && field.value.trim()) load(field.value, "track.vtt");
    if (form) form.addEventListener("submit", function () { sync(); });
    return { getCues: function () { return cues.slice(); }, load: load, serialize: function () { return global.MeelSubtitleEditor.serialize(cues); } };
  }
  global.MeelSubtitleEditor = global.MeelSubtitleEditor || {};
  global.MeelSubtitleEditor.init = init;
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", function () { init(); }); else init();
})(window);
