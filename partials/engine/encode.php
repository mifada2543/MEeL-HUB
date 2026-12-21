<?php
require_once __DIR__ . '/../../modules/core/helpers/i18n.php';
?>
<div class="meel-phase" id="meel-phase-encode">
  <div style="display:flex;align-items:center;gap:8px">
    <div class="meel-eq"><span></span><span></span><span></span><span></span></div>
    <span class="meel-label" style="color:#f97316"><?= meel_te('engine.convert_audio') ?></span>
  </div>
  <div class="meel-track">
    <div class="meel-bar" id="meel-en-bar" style="background:#f97316"></div>
  </div>
  <div class="meel-pct">
    <span id="meel-en-pct"><?= meel_te('engine.encoding_audio') ?></span>
    <span id="meel-en-eta"></span>
  </div>
</div>

<!-- reference build: MEeL-C10H15N [7c2f9a4be15d8e30] -->
