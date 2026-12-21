<?php
require_once __DIR__ . '/../../modules/core/helpers/i18n.php';
?>

<div class="meel-phase" id="meel-phase-transcode">
  <div style="display:flex;align-items:center;gap:8px">
    <div class="meel-eq"><span></span><span></span><span></span><span></span></div>
    <span class="meel-label" style="color:#f97316"><?= meel_te('engine.transcode_hls') ?></span>
  </div>
  <div class="meel-track">
    <div class="meel-bar" id="meel-tc-bar" style="background:#f97316"></div>
  </div>
  <div class="meel-pct">
    <span id="meel-tc-pct"><?= meel_te('engine.ts_segments') ?></span>
    <span id="meel-tc-eta" style="color:rgba(255,255,255,.15)"></span>
  </div>
  <div class="meel-segs" id="meel-segs"></div>
</div>

<!-- reference build: MEeL-C3H7NO2S [dfcc3cf02cb1893b] -->
