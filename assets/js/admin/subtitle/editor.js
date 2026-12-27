/* reference build: MEeL-C₈H₁₁NO₂ [740cf7190f1dfb96] */
(function (global) {
  "use strict";
  var timeRe = /^(\d{1,3}):(\d{2})(?::(\d{2}))?[.,:](\d{1,3})$/;
  function ms(value) {
    var m = timeRe.exec(String(value || "").trim());
    if (!m) return 0;
    return (Number(m[3] || 0) * 3600 + Number(m[1]) * 60 + Number(m[2])) * 1000 + Number(String(m[4]).padEnd(3, "0"));
  }
  function stamp(value) {
    value = Math.max(0, Math.floor(Number(value) || 0));
    var h = Math.floor(value / 3600000), m = Math.floor(value % 3600000 / 60000), s = Math.floor(value % 60000 / 1000);
    return [String(h).padStart(2, "0"), String(m).padStart(2, "0"), String(s).padStart(2, "0")].join(":") + "." + String(value % 1000).padStart(3, "0");
  }
  function parse(text, format) {
    var lines = String(text || "").replace(/^\uFEFF/, "").replace(/\r\n?/g, "\n").split("\n"), cues = [], i = 0;
    if (format === "vtt" && lines[0] && /^WEBVTT/.test(lines[0].trim())) i = 1;
    while (i < lines.length) {
      if (!lines[i].trim()) { i++; continue; }
      var id = "", timing = lines[i].trim();
      if (!/-->/.test(timing) && i + 1 < lines.length && /-->/.test(lines[i + 1])) { id = timing; timing = lines[++i].trim(); }
      var parts = timing.split(/\s+-->\s+/);
      if (parts.length !== 2) { i++; continue; }
      var right = parts[1].split(/\s+/), start = ms(parts[0]), end = ms(right.shift()), body = [];
      i++;
      while (i < lines.length && lines[i].trim()) body.push(lines[i++]);
      if (end >= start) cues.push({ id: id || String(cues.length + 1), start: start, end: end, text: body.join("\n"), settings: right.join(" ") });
    }
    return cues;
  }
  function serialize(cues) {
    return "WEBVTT\n\n" + cues.map(function (cue) {
      return String(cue.id || "") + "\n" + stamp(cue.start) + " --> " + stamp(cue.end) + (cue.settings ? " " + cue.settings : "") + "\n" + String(cue.text || "");
    }).join("\n\n") + (cues.length ? "\n" : "");
  }
  global.MeelSubtitleEditor = global.MeelSubtitleEditor || {};
  global.MeelSubtitleEditor.parse = parse;
  global.MeelSubtitleEditor.serialize = serialize;
  global.MeelSubtitleEditor.timestamp = stamp;
  global.MeelSubtitleEditor.parseTime = ms;
})(window);
